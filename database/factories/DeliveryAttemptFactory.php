<?php

namespace Database\Factories;

use App\Models\Delivery;
use App\Models\DeliveryAttempt;
use App\Support\DefaultTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryAttempt>
 */
class DeliveryAttemptFactory extends Factory
{
    protected $model = DeliveryAttempt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => DefaultTenant::projectId(),
            'delivery_id' => Delivery::factory(),
            'attempt_number' => 1,
            'request_headers' => [
                'content-type' => 'application/json',
                'x-webhook-event' => 'order.created',
            ],
            'request_body' => '{"id":"evt_demo","type":"order.created","data":{"amount":128000}}',
            'response_status' => 200,
            'response_headers' => ['content-type' => 'application/json'],
            'response_body' => '{"received":true}',
            'duration_ms' => fake()->numberBetween(40, 1200),
            'successful' => true,
            'error_message' => null,
            'exception_class' => null,
            'error_trace' => null,
            'attempted_at' => now(),
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'response_status' => 503,
            'response_body' => 'Service Unavailable',
            'successful' => false,
            'error_message' => 'Endpoint responded with HTTP 503.',
            'exception_class' => null,
            'error_trace' => null,
        ]);
    }
}
