<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertNotification extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'alert_rule_id',
        'organization_id',
        'project_id',
        'severity',
        'title',
        'message',
        'context',
        'channel_types',
        'status',
        'error',
        'triggered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'channel_types' => 'array',
            'triggered_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function severityBadgeClasses(): string
    {
        return match ($this->severity) {
            'critical' => 'bg-rose-500/10 text-rose-300 ring-rose-500/30',
            'warning' => 'bg-amber-500/10 text-amber-300 ring-amber-500/30',
            default => 'bg-sky-500/10 text-sky-300 ring-sky-500/30',
        };
    }
}
