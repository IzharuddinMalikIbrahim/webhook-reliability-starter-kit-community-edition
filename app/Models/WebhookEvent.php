<?php

namespace App\Models;

use App\Enums\WebhookEventStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class WebhookEvent extends Model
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
        'source_id',
        'event_type',
        'idempotency_key',
        'payload',
        'headers',
        'signature',
        'signature_valid',
        'is_simulated',
        'status',
        'duplicate_attempts',
        'last_duplicate_at',
        'replay_count',
        'last_replayed_at',
        'ip_address',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'headers' => 'array',
            'signature_valid' => 'boolean',
            'is_simulated' => 'boolean',
            'status' => WebhookEventStatus::class,
            'duplicate_attempts' => 'integer',
            'replay_count' => 'integer',
            'last_duplicate_at' => 'datetime',
            'last_replayed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function attempts(): HasManyThrough
    {
        return $this->hasManyThrough(DeliveryAttempt::class, Delivery::class);
    }

    public function prettyPayload(): string
    {
        return (string) json_encode(
            $this->payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    public function isDuplicate(): bool
    {
        return $this->duplicate_attempts > 0;
    }
}
