<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventStatus;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use App\Support\Telemetry\Telemetry;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class WebhookDeliveryService
{
    public function __construct(
        private readonly SignatureService $signatures,
        private readonly QueueControlService $queues,
        private readonly EndpointGuardService $guards,
        private readonly DeadLetterService $deadLetters,
        private readonly OrderingService $ordering,
        private readonly Telemetry $telemetry,
    ) {}

    /**
     * Attempt a single delivery and schedule a retry when it fails.
     */
    public function attempt(Delivery $delivery): Delivery
    {
        $delivery->refresh()->loadMissing(['endpoint', 'event']);

        /** @var Endpoint|null $endpoint */
        $endpoint = $delivery->endpoint;

        /** @var WebhookEvent|null $event */
        $event = $delivery->event;

        if ($endpoint === null || $event === null) {
            return $this->failPermanently($delivery, 'The endpoint or event no longer exists.');
        }

        if ($delivery->waiting_on_delivery_id !== null) {
            if (! $this->ordering->refreshChain($delivery)) {
                return $delivery;
            }

            $delivery->refresh();
        }

        $deferral = $this->queues->deferReason($delivery) ?? $this->guards->inspect($endpoint);

        if ($deferral !== null) {
            return $this->defer($delivery, $deferral);
        }

        $claimed = Delivery::query()
            ->whereKey($delivery->getKey())
            ->where('status', DeliveryStatus::Pending->value)
            ->update([
                'status' => DeliveryStatus::Delivering->value,
                'last_attempt_at' => now(),
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return $delivery->fresh() ?? $delivery;
        }

        $delivery->refresh()->loadMissing(['endpoint', 'event']);

        $attemptNumber = ((int) $delivery->attempts()->max('attempt_number')) + 1;
        $body = (string) $event->getRawOriginal('payload');
        $timestamp = now()->getTimestamp();
        $signature = $this->signatures->sign($body, $endpoint->secret, $timestamp);

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => (string) config('webhooks.delivery.user_agent'),
            'X-Webhook-Event' => $event->event_type,
            'X-Webhook-Delivery' => $delivery->uuid,
            'X-Webhook-Attempt' => (string) $attemptNumber,
            'X-Webhook-Idempotency-Key' => $event->idempotency_key,
            'X-Webhook-Timestamp' => (string) $timestamp,
            'X-Webhook-Replay' => (string) $delivery->replay_count,
            'X-Webhook-Signature' => $signature,
        ];

        $span = $this->telemetry->startSpan('webhook.delivery.http', [
            'hookrelay.delivery.uuid' => $delivery->uuid,
            'hookrelay.endpoint' => $endpoint->name,
            'hookrelay.attempt' => $attemptNumber,
            'http.request.method' => 'POST',
            'server.address' => $endpoint->url,
        ], $delivery->trace_id);

        $headers['traceparent'] = $span->traceparent();

        $startedAt = hrtime(true);
        $response = null;
        $exception = null;

        try {
            $response = Http::withHeaders($headers)
                ->withBody($body, 'application/json')
                ->connectTimeout((int) config('webhooks.retry.connect_timeout_seconds', 5))
                ->timeout($endpoint->timeout_seconds)
                ->post($endpoint->url);
        } catch (Throwable $throwable) {
            $exception = $throwable;
        }

        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);
        $successful = $response !== null && $response->successful();
        $responseBody = $response !== null
            ? Str::limit($response->body(), (int) config('webhooks.delivery.response_body_limit', 4000))
            : null;

        $errorMessage = match (true) {
            $response !== null && ! $successful => 'Endpoint responded with HTTP '.$response->status().'.',
            $exception !== null => Str::limit($exception->getMessage(), 1000),
            default => null,
        };

        if ($successful) {
            $span->setAttribute('http.response.status_code', $response?->status())->setOk();
        } else {
            $span->setError($errorMessage ?? 'Delivery failed');
        }

        $this->telemetry->finish($span);

        DeliveryAttempt::query()->create([
            'project_id' => $delivery->project_id,
            'trace_id' => $delivery->trace_id,
            'delivery_id' => $delivery->id,
            'attempt_number' => $attemptNumber,
            'request_headers' => $headers,
            'request_body' => $body,
            'response_status' => $response?->status(),
            'response_headers' => $response?->headers(),
            'response_body' => $responseBody,
            'duration_ms' => $durationMs,
            'successful' => $successful,
            'error_message' => $errorMessage,
            'exception_class' => $exception !== null ? $exception::class : null,
            'error_trace' => $exception?->getTraceAsString(),
            'attempted_at' => now(),
        ]);

        if ($successful) {
            $delivery->forceFill([
                'status' => DeliveryStatus::Succeeded,
                'attempt_count' => $attemptNumber,
                'response_status' => $response?->status(),
                'response_body' => $responseBody,
                'error_message' => null,
                'next_attempt_at' => null,
                'succeeded_at' => now(),
                'exhausted_at' => null,
            ])->save();

            $endpoint->forceFill(['last_success_at' => now()])->save();
            $this->guards->recordSuccess($endpoint);
            $this->deadLetters->resolveForDelivery($delivery);
            $this->syncEventStatus($event);
            $this->ordering->releaseNext($delivery);

            return $delivery;
        }

        $canRetry = $attemptNumber < $delivery->max_attempts;
        $nextAttemptAt = $canRetry
            ? now()->addSeconds($this->retryDelaySeconds($attemptNumber))
            : null;

        $delivery->forceFill([
            'status' => $canRetry ? DeliveryStatus::Pending : DeliveryStatus::Failed,
            'attempt_count' => $attemptNumber,
            'response_status' => $response?->status(),
            'response_body' => $responseBody,
            'error_message' => $errorMessage,
            'next_attempt_at' => $nextAttemptAt,
            'exhausted_at' => $canRetry ? null : now(),
        ])->save();

        $endpoint->forceFill(['last_failure_at' => now()])->save();
        $this->guards->recordFailure($endpoint);
        $this->syncEventStatus($event);

        if ($canRetry) {
            DeliverWebhook::dispatch($delivery)->delay($nextAttemptAt);
        } else {
            $this->deadLetters->capture($delivery);
            $this->ordering->releaseNext($delivery);
        }

        return $delivery;
    }

    public function retryDelaySeconds(int $attemptNumber): int
    {
        /** @var list<int> $delays */
        $delays = (array) config('webhooks.retry.delays', [10, 60, 300, 900, 3600]);

        if ($delays === []) {
            return 60;
        }

        $index = max(0, $attemptNumber - 1);

        return (int) ($delays[$index] ?? $delays[array_key_last($delays)]);
    }

    public function syncEventStatus(WebhookEvent $event): void
    {
        $statuses = $event->deliveries()->pluck('status');

        $status = match (true) {
            $statuses->isEmpty() => WebhookEventStatus::Received,
            $statuses->contains(
                static fn (DeliveryStatus $deliveryStatus): bool => in_array(
                    $deliveryStatus,
                    [DeliveryStatus::Pending, DeliveryStatus::Delivering],
                    true,
                ),
            ) => WebhookEventStatus::Processing,
            $statuses->every(
                static fn (DeliveryStatus $deliveryStatus): bool => $deliveryStatus === DeliveryStatus::Succeeded,
            ) => WebhookEventStatus::Delivered,
            $statuses->contains(
                static fn (DeliveryStatus $deliveryStatus): bool => $deliveryStatus === DeliveryStatus::Succeeded,
            ) => WebhookEventStatus::PartiallyFailed,
            default => WebhookEventStatus::Failed,
        };

        if ($event->status !== $status) {
            $event->forceFill(['status' => $status])->save();
        }
    }

    /**
     * @param  array{reason: string, retry_after: int}  $deferral
     */
    private function defer(Delivery $delivery, array $deferral): Delivery
    {
        $retryAfter = max(1, (int) $deferral['retry_after']);

        $delivery->forceFill([
            'status' => DeliveryStatus::Pending,
            'next_attempt_at' => now()->addSeconds($retryAfter),
            'deferral_count' => $delivery->deferral_count + 1,
        ])->save();

        if (config('queue.default') !== 'sync') {
            DeliverWebhook::dispatch($delivery)->delay($delivery->next_attempt_at);
        }

        return $delivery;
    }

    private function failPermanently(Delivery $delivery, string $message): Delivery
    {
        $delivery->forceFill([
            'status' => DeliveryStatus::Failed,
            'error_message' => $message,
            'next_attempt_at' => null,
            'exhausted_at' => now(),
        ])->save();

        $this->deadLetters->capture($delivery);

        return $delivery;
    }
}
