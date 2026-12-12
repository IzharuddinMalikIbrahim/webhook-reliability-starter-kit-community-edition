<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiKey extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'project_id',
        'created_by',
        'name',
        'key_prefix',
        'key_hash',
        'abilities',
        'last_used_at',
        'expires_at',
        'revoked_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'key_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  list<string>  $abilities
     * @return array{0: ApiKey, 1: string}
     */
    public static function generate(
        Organization $organization,
        ?Project $project,
        ?User $creator,
        string $name,
        array $abilities = [],
        ?\DateTimeInterface $expiresAt = null,
    ): array {
        $plaintext = 'hrk_'.Str::lower(Str::random(40));

        $apiKey = static::query()->create([
            'organization_id' => $organization->id,
            'project_id' => $project?->id,
            'created_by' => $creator?->id,
            'name' => $name,
            'key_prefix' => substr($plaintext, 0, 16),
            'key_hash' => hash('sha256', $plaintext),
            'abilities' => $abilities === [] ? null : $abilities,
            'expires_at' => $expiresAt,
        ]);

        return [$apiKey, $plaintext];
    }

    /**
     * Resolve a plaintext key to an active API key model.
     */
    public static function findByPlaintext(string $plaintext): ?self
    {
        $hash = hash('sha256', trim($plaintext));

        $apiKey = static::query()->where('key_hash', $hash)->first();

        if ($apiKey === null || ! $apiKey->isActive()) {
            return null;
        }

        $apiKey->forceFill(['last_used_at' => now()])->saveQuietly();

        return $apiKey;
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isActive(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();
    }

    public function mask(): string
    {
        return $this->key_prefix.'…';
    }
}
