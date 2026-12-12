<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AlertRule extends Model
{
    use HasFactory;

    public const METRICS = [
        'failure_rate',
        'failed_deliveries',
        'dlq_open',
        'circuit_open',
        'avg_latency_ms',
        'p95_latency_ms',
        'health_score',
        'quota_percent',
    ];

    public const COMPARISONS = ['gt', 'gte', 'lt', 'lte'];

    public const SEVERITIES = ['info', 'warning', 'critical'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'project_id',
        'name',
        'metric',
        'comparison',
        'threshold',
        'window',
        'severity',
        'cooldown_minutes',
        'is_active',
        'last_triggered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'threshold' => 'float',
            'cooldown_minutes' => 'integer',
            'is_active' => 'boolean',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(AlertNotification::class);
    }

    public function metricLabel(): string
    {
        return match ($this->metric) {
            'failure_rate' => 'Failed delivery rate (%)',
            'failed_deliveries' => 'Failed deliveries',
            'dlq_open' => 'Open dead letters',
            'circuit_open' => 'Open circuits',
            'avg_latency_ms' => 'Average latency (ms)',
            'p95_latency_ms' => 'P95 latency (ms)',
            'health_score' => 'Lowest endpoint health score',
            'quota_percent' => 'Usage quota used (%)',
            default => $this->metric,
        };
    }

    public function comparisonLabel(): string
    {
        return match ($this->comparison) {
            'gt' => '>',
            'gte' => '≥',
            'lt' => '<',
            'lte' => '≤',
            default => $this->comparison,
        };
    }

    public function isInCooldown(): bool
    {
        if ($this->last_triggered_at === null) {
            return false;
        }

        return $this->last_triggered_at->copy()->addMinutes($this->cooldown_minutes)->isFuture();
    }

    public function breach(float $value): bool
    {
        return match ($this->comparison) {
            'gt' => $value > $this->threshold,
            'gte' => $value >= $this->threshold,
            'lt' => $value < $this->threshold,
            'lte' => $value <= $this->threshold,
            default => false,
        };
    }
}
