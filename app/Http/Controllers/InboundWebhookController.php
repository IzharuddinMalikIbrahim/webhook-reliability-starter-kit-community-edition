<?php

namespace App\Http\Controllers;

use App\Exceptions\QuotaExceededException;
use App\Models\Source;
use App\Services\SignatureService;
use App\Services\WebhookIngestService;
use App\Support\Telemetry\Telemetry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class InboundWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        Source $source,
        SignatureService $signatures,
        WebhookIngestService $ingest,
        Telemetry $telemetry,
    ): JsonResponse {
        if (! $source->is_active) {
            return response()->json([
                'message' => 'This webhook source is disabled.',
            ], 403);
        }

        $rawPayload = $request->getContent();
        $signature = $request->header($source->signatureHeaderName());

        if (! $signatures->verify($rawPayload, $source->secret, is_string($signature) ? $signature : null)) {
            Log::warning('Webhook signature verification failed', [
                'source' => $source->slug,
                'ip' => $request->ip(),
                'signature_header' => $source->signatureHeaderName(),
            ]);

            return response()->json([
                'message' => 'Invalid webhook signature.',
            ], 401);
        }

        $incoming = $telemetry->extractTraceparent($request->header('traceparent'));
        $span = $telemetry->startSpan('webhook.ingest', [
            'hookrelay.source' => $source->slug,
            'hookrelay.project_id' => $source->project_id,
            'http.request.method' => 'POST',
        ], $incoming['trace_id'] ?? null, $incoming['span_id'] ?? null);

        try {
            $result = $ingest->ingest(
                $source,
                $rawPayload,
                $request->headers->all(),
                $signature,
                $request->ip(),
                false,
                $span->traceId,
            );
        } catch (QuotaExceededException $exception) {
            $span->setError($exception->getMessage());
            $telemetry->finish($span);

            return response()->json([
                'message' => $exception->getMessage(),
                'quota' => $exception->quotaType,
            ], 429);
        } catch (ValidationException $exception) {
            $span->setError('Invalid payload');
            $telemetry->finish($span);

            return response()->json([
                'message' => 'The webhook payload is invalid.',
                'errors' => $exception->errors(),
            ], 422);
        }

        $event = $result['event'];
        $span->setAttribute('hookrelay.event_id', $event->uuid)->setOk();
        $telemetry->finish($span);

        return response()->json([
            'received' => true,
            'duplicate' => $result['duplicate'],
            'event' => [
                'id' => $event->uuid,
                'type' => $event->event_type,
                'status' => $event->status->value,
            ],
            'deliveries_queued' => $result['deliveries'],
            'trace_id' => $span->traceId,
        ], $result['duplicate'] ? 200 : 202);
    }
}
