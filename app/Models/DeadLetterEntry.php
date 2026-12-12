<?php

namespace App\Models;

use App\Enums\DeadLetterErrorType;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeadLetterEntry extends Model
{
    use Concerns\BelongsToProject;
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_id',
        'uuid',
        'delivery_id',
        'webhook_event_id',
        'endpoint_id',
        'source_id',
        'event_type',
        'endpoint_name',
        'source_name',
        'error_type',
        'error_message',
        'payload',
        'headers',
        'response_status',
        'response_body',
        'attempt_count',
        'retry_count',
        'failed_at',
        'requeued_at',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'headers' => 'array',
            'error_type' => DeadLetterErrorType::class,
            'response_status' => 'integer',
            'attempt_count' => 'integer',
            'retry_count' => 'integer',
            'failed_at' => 'datetime',
            'requeued_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(WebhookEvent::class, 'webhook_event_id');
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(Endpoint::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function isOpen(): bool
    {
        return $this->resolved_at === null;
    }

    public function prettyPayload(): string
    {
        return (string) json_encode(
            $this->payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }
}
