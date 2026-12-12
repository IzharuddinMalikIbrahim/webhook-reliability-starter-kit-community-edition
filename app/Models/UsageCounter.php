<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageCounter extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'project_id',
        'period',
        'events_count',
        'deliveries_count',
        'dlq_count',
        'replay_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'events_count' => 'integer',
            'deliveries_count' => 'integer',
            'dlq_count' => 'integer',
            'replay_count' => 'integer',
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

    public static function currentPeriod(): string
    {
        return now()->format('Y-m');
    }

    public static function forProject(int $organizationId, int $projectId, ?string $period = null): self
    {
        return static::query()->firstOrCreate(
            [
                'organization_id' => $organizationId,
                'project_id' => $projectId,
                'period' => $period ?? self::currentPeriod(),
            ],
        );
    }

    public function bump(string $column, int $amount = 1): void
    {
        if ($amount === 0) {
            return;
        }

        static::query()
            ->whereKey($this->id)
            ->increment($column, $amount);

        $this->forceFill([$column => $this->{$column} + $amount]);
    }
}
