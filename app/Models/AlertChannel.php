<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertChannel extends Model
{
    use HasFactory;

    public const TYPES = ['log', 'webhook', 'slack', 'mail'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'project_id',
        'name',
        'type',
        'config',
        'is_active',
        'last_used_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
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

    public function typeLabel(): string
    {
        return match ($this->type) {
            'log' => 'Log',
            'webhook' => 'Webhook',
            'slack' => 'Slack',
            'mail' => 'Email',
            default => ucfirst($this->type),
        };
    }
}
