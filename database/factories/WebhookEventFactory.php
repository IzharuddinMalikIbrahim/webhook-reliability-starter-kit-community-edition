<?php

namespace Database\Factories;

use App\Enums\WebhookEventStatus;
use App\Models\Source;
use App\Models\WebhookEvent;
use App\Support\DefaultTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WebhookEvent>
 */
class WebhookEventFactory extends Factory
{
    protected $model = WebhookEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $id = 'evt_'.Str::lower(Str::random(16));

        return [
            'uuid' => (string) Str::uuid(),
            'project_id' => DefaultTenant::projectId(),
            'source_id' => Source::factory(),
            'event_type' => fake()->randomElement(['order.created', 'payment.succeeded', 'customer.created']),
            'idempotency_key' => $id,
            'payload' => [
                'id' => $id,
                'type' => 'order.created',
                'created_at' => now()->toIso8601String(),
                'data' => [
                    'order_id' => 'ord_'.fake()->numerify('####'),
                    'amount' => fake()->numberBetween(10000, 500000),
                    'currency' => 'IDR',
                ],
            ],
            'headers' => ['content-type' => 'application/json'],
            'signature' => null,
            'signature_valid' => true,
            'is_simulated' => false,
            'status' => WebhookEventStatus::Received,
            'duplicate_attempts' => 0,
            'replay_count' => 0,
            'ip_address' => fake()->ipv4(),
        ];
    }
}
