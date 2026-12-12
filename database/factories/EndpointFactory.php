<?php

namespace Database\Factories;

use App\Enums\QueuePriority;
use App\Models\Endpoint;
use App\Support\DefaultTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Endpoint>
 */
class EndpointFactory extends Factory
{
    protected $model = Endpoint::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => DefaultTenant::projectId(),
            'name' => fake()->company().' Receiver',
            'url' => 'https://example.com/webhooks/'.fake()->slug(2),
            'description' => fake()->sentence(),
            'secret' => 'whsec_'.Str::random(32),
            'event_types' => null,
            'max_attempts' => (int) config('webhooks.retry.default_max_attempts', 5),
            'timeout_seconds' => (int) config('webhooks.retry.default_timeout_seconds', 10),
            'queue_priority' => QueuePriority::Normal,
            'max_requests_per_second' => 10,
            'max_concurrent_requests' => 10,
            'circuit_failure_threshold' => 5,
            'circuit_cooldown_seconds' => 60,
            'ordering_enabled' => false,
            'ordering_key_path' => 'data.order_id',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
