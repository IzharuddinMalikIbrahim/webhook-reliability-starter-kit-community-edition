<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventStatus;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_renders_with_traffic(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create(['name' => 'Stripe Payments']);
        $endpoint = Endpoint::factory()->create(['name' => 'CRM Receiver']);
        $event = WebhookEvent::factory()->create([
            'source_id' => $source->id,
            'event_type' => 'order.created',
            'status' => WebhookEventStatus::Failed,
            'duplicate_attempts' => 3,
        ]);
        Delivery::factory()->failed()->create([
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Webhook operations overview')
            ->assertSee('order.created')
            ->assertSee('CRM Receiver');
    }

    public function test_the_dashboard_renders_for_an_empty_database(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('No events received yet')
            ->assertSee('Everything is delivering');
    }

    public function test_delivery_health_counts_use_enum_values(): void
    {
        $source = Source::factory()->create();
        $event = WebhookEvent::factory()->create(['source_id' => $source->id]);

        Delivery::factory()->succeeded()->create(['webhook_event_id' => $event->id]);
        Delivery::factory()->failed()->create(['webhook_event_id' => $event->id]);
        Delivery::factory()->create([
            'webhook_event_id' => $event->id,
            'status' => DeliveryStatus::Pending,
        ]);

        $response = $this->actingAs(User::factory()->create())->get(route('dashboard'));

        $response->assertOk()
            ->assertViewHas('succeeded', 1)
            ->assertViewHas('failed', 1)
            ->assertViewHas('pending', 1);
    }
}
