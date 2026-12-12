<?php

namespace App\Services;

use App\Enums\CircuitState;
use App\Enums\DeliveryStatus;
use App\Models\AlertChannel;
use App\Models\AlertNotification;
use App\Models\AlertRule;
use App\Models\DeadLetterEntry;
use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Models\Endpoint;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AlertService
{
    public function __construct(
        private readonly HealthMetricsService $metrics,
        private readonly EndpointHealthService $health,
        private readonly UsageQuotaService $usage,
    ) {}

    public function evaluateAll(): int
    {
        if (! (bool) config('webhooks.alerts.enabled', true)) {
            return 0;
        }

        $triggered = 0;

        AlertRule::query()
            ->where('is_active', true)
            ->with(['organization', 'project'])
            ->each(function (AlertRule $rule) use (&$triggered): void {
                if ($this->evaluateRule($rule) !== null) {
                    $triggered++;
                }
            });

        return $triggered;
    }

    public function evaluateRule(AlertRule $rule): ?AlertNotification
    {
        if (! $rule->is_active || $rule->isInCooldown()) {
            return null;
        }

        $value = $this->metricValue($rule);

        if ($value === null || ! $rule->breach($value)) {
            return null;
        }

        $notification = $this->dispatch($rule, $value);

        $rule->forceFill(['last_triggered_at' => now()])->save();

        return $notification;
    }

    public function metricValue(AlertRule $rule): ?float
    {
        $projectIds = $rule->project_id !== null
            ? [$rule->project_id]
            : $rule->organization->projects()->pluck('id')->all();

        if ($projectIds === []) {
            return null;
        }

        $start = $this->windowStart($rule->window ?? '24h');

        return match ($rule->metric) {
            'failure_rate' => $this->failureRate($projectIds, $start),
            'failed_deliveries' => (float) Delivery::query()
                ->whereIn('project_id', $projectIds)
                ->where('status', DeliveryStatus::Failed->value)
                ->where('created_at', '>=', $start)
                ->count(),
            'dlq_open' => (float) DeadLetterEntry::query()
                ->whereIn('project_id', $projectIds)
                ->whereNull('resolved_at')
                ->count(),
            'circuit_open' => (float) Endpoint::query()
                ->whereIn('project_id', $projectIds)
                ->where('circuit_state', CircuitState::Open->value)
                ->count(),
            'avg_latency_ms' => $this->averageLatency($projectIds, $start),
            'p95_latency_ms' => $this->p95Latency($projectIds, $start),
            'health_score' => $this->lowestHealthScore($projectIds),
            'quota_percent' => $this->highestQuotaPercent($rule),
            default => null,
        };
    }

    public function dispatch(AlertRule $rule, float $value): AlertNotification
    {
        $notification = AlertNotification::query()->create([
            'alert_rule_id' => $rule->id,
            'organization_id' => $rule->organization_id,
            'project_id' => $rule->project_id,
            'severity' => $rule->severity,
            'title' => $rule->name,
            'message' => $this->message($rule, $value),
            'context' => [
                'metric' => $rule->metric,
                'value' => $value,
                'comparison' => $rule->comparison,
                'threshold' => $rule->threshold,
                'window' => $rule->window,
            ],
            'channel_types' => [],
            'status' => 'sent',
            'triggered_at' => now(),
        ]);

        $channels = $this->channelsFor($rule);
        $sent = [];
        $errors = [];

        foreach ($channels as $channel) {
            try {
                $this->send($channel, $notification);
                $channel->forceFill(['last_used_at' => now()])->saveQuietly();
                $sent[] = $channel->type;
            } catch (Throwable $exception) {
                $errors[] = $channel->name.': '.$exception->getMessage();
            }
        }

        $notification->forceFill([
            'channel_types' => array_values(array_unique($sent)),
            'status' => $errors === [] ? 'sent' : ($sent === [] ? 'failed' : 'partial'),
            'error' => $errors === [] ? null : implode(' | ', $errors),
        ])->save();

        return $notification;
    }

    public function testChannel(AlertChannel $channel): bool
    {
        $probe = new AlertNotification([
            'organization_id' => $channel->organization_id,
            'project_id' => $channel->project_id,
            'severity' => 'info',
            'title' => 'HookRelay test alert',
            'message' => 'This is a test alert from the HookRelay alert manager.',
            'context' => ['test' => true],
            'triggered_at' => now(),
        ]);

        $this->send($channel, $probe);

        $channel->forceFill(['last_used_at' => now()])->saveQuietly();

        return true;
    }

    private function send(AlertChannel $channel, AlertNotification $notification): void
    {
        $config = $channel->config ?? [];
        $text = $notification->title.' — '.$notification->message;

        match ($channel->type) {
            'log' => Log::warning('[HookRelay alert] '.$text, $notification->context ?? []),
            'webhook' => Http::timeout(5)->post($this->requireUrl($config), [
                'source' => 'hookrelay',
                'severity' => $notification->severity,
                'title' => $notification->title,
                'message' => $notification->message,
                'context' => $notification->context,
                'triggered_at' => $notification->triggered_at?->toIso8601String(),
            ])->throw(),
            'slack' => Http::timeout(5)->post($this->requireUrl($config), [
                'text' => "*{$notification->title}*\n{$notification->message}",
            ])->throw(),
            'mail' => $this->sendMail($config, $notification),
            default => throw new \RuntimeException("Unsupported alert channel type [{$channel->type}]."),
        };
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sendMail(array $config, AlertNotification $notification): void
    {
        $recipients = $config['to'] ?? [];

        if (is_string($recipients)) {
            $recipients = array_filter(array_map('trim', explode(',', $recipients)));
        }

        if ($recipients === []) {
            throw new \RuntimeException('No email recipients configured.');
        }

        Mail::raw($notification->title.' — '.$notification->message, function ($message) use ($recipients, $notification): void {
            $message->to($recipients)->subject('[HookRelay] '.$notification->title);
        });
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function requireUrl(array $config): string
    {
        $url = (string) ($config['url'] ?? '');

        if ($url === '') {
            throw new \RuntimeException('No webhook URL configured.');
        }

        return $url;
    }

    /**
     * @return array<int, AlertChannel>
     */
    private function channelsFor(AlertRule $rule): array
    {
        return AlertChannel::query()
            ->where('organization_id', $rule->organization_id)
            ->where('is_active', true)
            ->where(function ($query) use ($rule): void {
                $query->whereNull('project_id');

                if ($rule->project_id !== null) {
                    $query->orWhere('project_id', $rule->project_id);
                }
            })
            ->get()
            ->all();
    }

    /**
     * @param  list<int>  $projectIds
     */
    private function failureRate(array $projectIds, Carbon $start): ?float
    {
        $counts = Delivery::query()
            ->whereIn('project_id', $projectIds)
            ->where('created_at', '>=', $start)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $finished = (int) ($counts[DeliveryStatus::Succeeded->value] ?? 0)
            + (int) ($counts[DeliveryStatus::Failed->value] ?? 0);

        if ($finished === 0) {
            return null;
        }

        return round(((int) ($counts[DeliveryStatus::Failed->value] ?? 0) / $finished) * 100, 2);
    }

    /**
     * @param  list<int>  $projectIds
     */
    private function averageLatency(array $projectIds, Carbon $start): ?float
    {
        $average = $this->attemptQuery($projectIds, $start)->avg('duration_ms');

        return $average !== null ? round((float) $average) : null;
    }

    /**
     * @param  list<int>  $projectIds
     */
    private function p95Latency(array $projectIds, Carbon $start): ?float
    {
        $durations = $this->attemptQuery($projectIds, $start)
            ->pluck('duration_ms')
            ->filter()
            ->map(static fn ($duration): int => (int) $duration)
            ->values();

        if ($durations->isEmpty()) {
            return null;
        }

        return (float) $this->metrics->percentile($durations->all(), 0.95);
    }

    /**
     * @param  list<int>  $projectIds
     * @return Builder<DeliveryAttempt>
     */
    private function attemptQuery(array $projectIds, Carbon $start)
    {
        return DeliveryAttempt::query()
            ->whereIn('project_id', $projectIds)
            ->where('attempted_at', '>=', $start);
    }

    /**
     * @param  list<int>  $projectIds
     */
    private function lowestHealthScore(array $projectIds): ?float
    {
        $endpoints = Endpoint::query()->whereIn('project_id', $projectIds)->get();

        if ($endpoints->isEmpty()) {
            return null;
        }

        return (float) $endpoints->min(function (Endpoint $endpoint): int {
            if ($endpoint->health_score !== null) {
                return $endpoint->health_score;
            }

            return $this->health->score($endpoint)['score'];
        });
    }

    private function highestQuotaPercent(AlertRule $rule): ?float
    {
        $summary = $this->usage->summary($rule->organization);
        $percents = collect([
            $summary['events']['percent'],
            $summary['deliveries']['percent'],
            $summary['projects']['percent'],
            $summary['members']['percent'],
            $summary['endpoints']['percent'],
        ])->filter(static fn ($percent) => $percent !== null);

        return $percents->isEmpty() ? null : (float) $percents->max();
    }

    private function windowStart(string $window): Carbon
    {
        return $this->metrics->windowStart($window);
    }

    private function message(AlertRule $rule, float $value): string
    {
        return sprintf(
            '%s is %s (%s %s).',
            $rule->metricLabel(),
            $value,
            $rule->comparisonLabel(),
            $rule->threshold,
        );
    }
}
