<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\QueuePriority;
use App\Jobs\DeliverWebhook;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\QueueControl;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QueueManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_queue_dashboard_renders_queue_depth_and_workers(): void
    {
        Endpoint::factory()->create(['name' => 'Queue Receiver', 'queue_priority' => QueuePriority::High]);
        QueueControl::query()->create(['queue_name' => '*', 'max_concurrency' => 25]);

        $this->actingAs(User::factory()->create())
            ->get(route('queue.index'))
            ->assertOk()
            ->assertSee('Queue & worker management')
            ->assertSee('webhooks.high')
            ->assertSee('webhooks.normal');
    }

    public function test_a_queue_can_be_paused_and_resumed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('queue.pause'), ['queue' => 'webhooks.normal'])
            ->assertRedirect();

        $this->assertDatabaseHas('queue_controls', [
            'queue_name' => 'webhooks.normal',
            'is_paused' => true,
        ]);

        $this->actingAs($user)
            ->post(route('queue.resume'), ['queue' => 'webhooks.normal'])
            ->assertRedirect();

        $this->assertDatabaseHas('queue_controls', [
            'queue_name' => 'webhooks.normal',
            'is_paused' => false,
        ]);
    }

    public function test_global_delivery_concurrency_can_be_updated(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('queue.concurrency'), ['max_concurrency' => 42])
            ->assertRedirect();

        $this->assertDatabaseHas('queue_controls', [
            'queue_name' => '*',
            'max_concurrency' => 42,
        ]);
    }

    public function test_stale_in_progress_deliveries_can_be_recovered(): void
    {
        Queue::fake();

        $delivery = Delivery::factory()->create([
            'status' => DeliveryStatus::Delivering,
            'last_attempt_at' => now()->subMinutes(15),
        ]);

        $this->actingAs(User::factory()->create())
            ->post(route('queue.recover'))
            ->assertRedirect();

        $delivery->refresh();

        $this->assertSame(DeliveryStatus::Pending, $delivery->status);
        $this->assertNotNull($delivery->last_recovered_at);
        Queue::assertPushed(DeliverWebhook::class, 1);
    }

    public function test_the_scheduler_skips_deliveries_on_a_paused_queue(): void
    {
        Queue::fake();

        $endpoint = Endpoint::factory()->create(['queue_priority' => QueuePriority::High]);
        QueueControl::query()->create(['queue_name' => 'webhooks.high', 'is_paused' => true]);

        $delivery = Delivery::factory()->create([
            'endpoint_id' => $endpoint->id,
            'status' => DeliveryStatus::Pending,
            'next_attempt_at' => now(),
        ]);
        $delivery->forceFill(['updated_at' => now()->subMinute()])->saveQuietly();

        $this->artisan('webhooks:process-due')->assertSuccessful();

        Queue::assertNothingPushed();

        QueueControl::query()->where('queue_name', 'webhooks.high')->update(['is_paused' => false]);

        $this->artisan('webhooks:process-due')->assertSuccessful();

        Queue::assertPushed(DeliverWebhook::class, 1);
    }
}
