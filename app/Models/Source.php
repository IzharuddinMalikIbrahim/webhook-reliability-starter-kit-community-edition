<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Source extends Model
{
    use Concerns\BelongsToProject;
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_id',
        'name',
        'slug',
        'provider',
        'description',
        'secret',
        'signature_header',
        'is_active',
        'last_event_at',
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
            'is_active' => 'boolean',
            'last_event_at' => 'datetime',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(WebhookEvent::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function signatureHeaderName(): string
    {
        return $this->signature_header ?: (string) config('webhooks.signature.header');
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'source';
        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    protected static function booted(): void
    {
        static::creating(function (Source $source): void {
            if (blank($source->slug)) {
                $source->slug = static::generateUniqueSlug($source->name);
            }
        });
    }
}
