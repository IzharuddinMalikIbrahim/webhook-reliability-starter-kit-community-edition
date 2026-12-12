<?php

namespace Database\Factories;

use App\Models\Source;
use App\Support\DefaultTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    protected $model = Source::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company().' Webhooks';

        return [
            'project_id' => DefaultTenant::projectId(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 999999),
            'provider' => fake()->randomElement(['stripe', 'shopify', 'github', 'custom']),
            'description' => fake()->sentence(),
            'secret' => 'whsec_'.Str::random(32),
            'signature_header' => 'X-Webhook-Signature',
            'is_active' => true,
            'last_event_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
