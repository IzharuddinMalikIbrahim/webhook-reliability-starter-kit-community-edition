<?php

namespace Database\Factories;

use App\Models\ApiKey;
use App\Support\DefaultTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiKey>
 */
class ApiKeyFactory extends Factory
{
    protected $model = ApiKey::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => DefaultTenant::organizationId(),
            'project_id' => DefaultTenant::projectId(),
            'created_by' => null,
            'name' => fake()->words(2, true),
            'key_prefix' => 'hrk_'.Str::lower(Str::random(11)),
            'key_hash' => hash('sha256', 'hrk_'.Str::random(40)),
            'abilities' => null,
            'last_used_at' => null,
            'expires_at' => null,
            'revoked_at' => null,
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => ['revoked_at' => now()]);
    }
}
