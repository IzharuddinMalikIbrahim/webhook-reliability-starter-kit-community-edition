<?php

namespace Tests\Feature;

use App\Models\Endpoint;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SourceAndEndpointManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_source_can_be_created_with_a_generated_secret_and_slug(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->post(route('sources.store'), [
                'name' => 'Stripe Payments',
                'provider' => 'stripe',
                'signature_header' => 'X-Webhook-Signature',
                'is_active' => '1',
            ]);

        $source = Source::query()->firstOrFail();

        $response->assertRedirect(route('sources.show', $source));

        $this->assertSame('stripe-payments', $source->slug);
        $this->assertStringStartsWith('whsec_', $source->secret);
        $this->assertTrue($source->is_active);
    }

    public function test_a_source_update_keeps_the_existing_secret_when_left_blank(): void
    {
        $source = Source::factory()->create(['secret' => 'whsec_existing_secret_value']);

        $this->actingAs(User::factory()->create())
            ->put(route('sources.update', $source), [
                'name' => 'Renamed Source',
                'slug' => $source->slug,
                'signature_header' => 'X-Webhook-Signature',
                'secret' => '',
                'is_active' => '1',
            ])
            ->assertRedirect(route('sources.show', $source));

        $source->refresh();

        $this->assertSame('Renamed Source', $source->name);
        $this->assertSame('whsec_existing_secret_value', $source->secret);
    }

    public function test_an_endpoint_can_be_created_with_a_parsed_event_filter(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->post(route('endpoints.store'), [
                'name' => 'CRM Sync',
                'url' => 'https://crm.example.com/webhooks',
                'event_types' => 'order.created, payment.succeeded,',
                'max_attempts' => 5,
                'timeout_seconds' => 10,
                'is_active' => '1',
            ]);

        $endpoint = Endpoint::query()->firstOrFail();

        $response->assertRedirect(route('endpoints.index'));

        $this->assertSame(['order.created', 'payment.succeeded'], $endpoint->event_types);
        $this->assertStringStartsWith('whsec_', $endpoint->secret);
        $this->assertTrue($endpoint->subscribesTo('order.created'));
        $this->assertFalse($endpoint->subscribesTo('customer.created'));
    }

    public function test_an_endpoint_can_be_deleted(): void
    {
        $endpoint = Endpoint::factory()->create();

        $this->actingAs(User::factory()->create())
            ->delete(route('endpoints.destroy', $endpoint))
            ->assertRedirect(route('endpoints.index'));

        $this->assertDatabaseMissing('endpoints', ['id' => $endpoint->id]);
    }

    public function test_endpoint_pages_render_the_reliability_controls(): void
    {
        $endpoint = Endpoint::factory()->create(['ordering_enabled' => true]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('endpoints.show', $endpoint))
            ->assertOk()
            ->assertSee('Reliability controls')
            ->assertSee('Event ordering');

        $this->actingAs($user)
            ->get(route('endpoints.edit', $endpoint))
            ->assertOk()
            ->assertSee('Queue & rate controls', false)
            ->assertSee('Enforce event ordering');

        $this->actingAs($user)
            ->get(route('endpoints.create'))
            ->assertOk()
            ->assertSee('Queue & rate controls', false);
    }
}
