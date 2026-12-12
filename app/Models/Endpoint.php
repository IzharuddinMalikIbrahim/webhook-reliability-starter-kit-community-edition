<?php

namespace App\Models;

use App\Enums\CircuitState;
use App\Enums\QueuePriority;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Endpoint extends Model
{
    use Concerns\BelongsToProject;
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_id',
        'name',
        'url',
        'description',
        'secret',
        'event_types',
        'max_attempts',
        'timeout_seconds',
        'queue_name',
        'queue_priority',
        'max_requests_per_second',
        'max_concurrent_requests',
        'circuit_failure_threshold',
        'circuit_cooldown_seconds',
        'circuit_state',
        'consecutive_failures',
        'circuit_opened_at',
        'cooldown_until',
        'ordering_enabled',
        'ordering_key_path',
        'is_active',
        'last_success_at',
        'last_failure_at',
        'health_score',
        'health_grade',
        'health_scored_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'secret',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'event_types' => 'array',
            'max_attempts' => 'integer',
            'timeout_seconds' => 'integer',
            'queue_priority' => QueuePriority::class,
            'max_requests_per_second' => 'integer',
            'max_concurrent_requests' => 'integer',
            'circuit_failure_threshold' => 'integer',
            'circuit_cooldown_seconds' => 'integer',
            'circuit_state' => CircuitState::class,
            'consecutive_failures' => 'integer',
            'circuit_opened_at' => 'datetime',
            'cooldown_until' => 'datetime',
            'ordering_enabled' => 'boolean',
            'is_active' => 'boolean',
            'last_success_at' => 'datetime',
            'last_failure_at' => 'datetime',
            'health_score' => 'integer',
            'health_scored_at' => 'datetime',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function deadLetterEntries(): HasMany
    {
        return $this->hasMany(DeadLetterEntry::class);
    }

    public function subscribesTo(string $eventType): bool
    {
        $types = $this->event_types ?? [];

        return $types === []
            || in_array('*', $types, true)
            || in_array($eventType, $types, true);
    }

    public function eventTypeList(): string
    {
        $types = $this->event_types ?? [];

        return $types === [] ? 'All events' : implode(', ', $types);
    }

    public function queueName(): string
    {
        if (filled($this->queue_name)) {
            return (string) $this->queue_name;
        }

        return ($this->queue_priority ?? QueuePriority::Normal)->queueName();
    }

    public function isCoolingDown(): bool
    {
        return $this->cooldown_until !== null && $this->cooldown_until->isFuture();
    }

    public function cooldownRemainingSeconds(): int
    {
        if (! $this->isCoolingDown()) {
            return 0;
        }

        return max(0, (int) now()->diffInSeconds($this->cooldown_until, false));
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    #[Scope]
    protected function circuitOpen(Builder $query): Builder
    {
        return $query->where('circuit_state', CircuitState::Open->value);
    }
}
