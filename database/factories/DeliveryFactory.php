<?php

namespace Database\Factories;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\WebhookEvent;
use App\Support\DefaultTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Delivery>
 */
class DeliveryFactory extends Factory
{
    protected $model = Delivery::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'project_id' => DefaultTenant::projectId(),
            'webhook_event_id' => WebhookEvent::factory(),
            'endpoint_id' => Endpoint::factory(),
            'status' => DeliveryStatus::Pending,
            'attempt_count' => 0,
            'max_attempts' => 5,
            'replay_count' => 0,
            'deferral_count' => 0,
            'next_attempt_at' => now(),
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (): array => [
            'status' => DeliveryStatus::Succeeded,
            'attempt_count' => 1,
            'response_status' => 200,
            'response_body' => '{"ok":true}',
            'next_attempt_at' => null,
            'succeeded_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => DeliveryStatus::Failed,
            'attempt_count' => 5,
            'response_status' => 503,
            'response_body' => 'Service Unavailable',
            'error_message' => 'Endpoint responded with HTTP 503.',
            'next_attempt_at' => null,
            'exhausted_at' => now(),
        ]);
    }
}
