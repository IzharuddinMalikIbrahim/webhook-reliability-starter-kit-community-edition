<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Delivery extends Model
{
    use Concerns\BelongsToProject;
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_id',
        'trace_id',
        'uuid',
        'webhook_event_id',
        'endpoint_id',
        'status',
        'attempt_count',
        'max_attempts',
        'order_key',
        'waiting_on_delivery_id',
        'replay_count',
        'deferral_count',
        'response_status',
        'response_body',
        'error_message',
        'next_attempt_at',
        'last_attempt_at',
        'succeeded_at',
        'exhausted_at',
        'last_recovered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'waiting_on_delivery_id' => 'integer',
            'replay_count' => 'integer',
            'deferral_count' => 'integer',
            'response_status' => 'integer',
            'next_attempt_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'succeeded_at' => 'datetime',
            'exhausted_at' => 'datetime',
            'last_recovered_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(WebhookEvent::class, 'webhook_event_id');
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(Endpoint::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(DeliveryAttempt::class)->orderBy('attempt_number');
    }

    public function latestAttempt(): HasOne
    {
        return $this->hasOne(DeliveryAttempt::class)->latestOfMany('attempt_number');
    }

    public function waitingOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'waiting_on_delivery_id');
    }

    public function blockedBy(): ?self
    {
        return $this->waiting_on_delivery_id !== null
            ? self::query()->find($this->waiting_on_delivery_id)
            : null;
    }

    public function isOrderBlocked(): bool
    {
        return $this->waiting_on_delivery_id !== null;
    }

    public function isInFlight(): bool
    {
        return in_array($this->status, [DeliveryStatus::Pending, DeliveryStatus::Delivering], true);
    }

    public function canBeReplayed(): bool
    {
        return ! $this->isInFlight();
    }

    public function queueName(): string
    {
        return $this->endpoint?->queueName() ?? 'webhooks.normal';
    }

    public function resetForReplay(): void
    {
        $this->forceFill([
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
            'replay_count' => $this->replay_count + 1,
            'deferral_count' => 0,
            'response_status' => null,
            'response_body' => null,
            'error_message' => null,
            'next_attempt_at' => now(),
            'waiting_on_delivery_id' => null,
            'succeeded_at' => null,
            'exhausted_at' => null,
        ])->save();
    }

    #[Scope]
    protected function failed(Builder $query): Builder
    {
        return $query->where('status', DeliveryStatus::Failed->value);
    }

    #[Scope]
    protected function pending(Builder $query): Builder
    {
        return $query->where('status', DeliveryStatus::Pending->value);
    }

    #[Scope]
    protected function ready(Builder $query): Builder
    {
        return $query->whereNull('waiting_on_delivery_id');
    }
}
