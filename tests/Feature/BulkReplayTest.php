<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BulkReplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_selected_events_are_replayed_to_matching_endpoints(): void
    {
        Queue::fake();

        [$user, $project] = $this->owner();
        $source = Source::factory()->create(['project_id' => $project->id]);
        Endpoint::factory()->create(['project_id' => $project->id, 'event_types' => null]);

        $events = collect(range(1, 3))->map(fn (int $index): WebhookEvent => WebhookEvent::factory()->create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'event_type' => 'order.created',
        ]));

        $response = $this->actingAs($user)->post(route('events.bulk-replay.store'), [
            'event_ids' => [$events[0]->id, $events[1]->id],
        ]);

        $response->assertRedirect(route('events.index'));
        $response->assertSessionHas('status');

        $this->assertSame(2, Delivery::query()->count());
        $this->assertSame(1, $events[0]->fresh()->replay_count);
        $this->assertSame(1, $events[1]->fresh()->replay_count);
        $this->assertSame(0, $events[2]->fresh()->replay_count);
    }

    public function test_filtered_replay_replays_every_matching_event_up_to_the_limit(): void
    {
        Queue::fake();

        [$user, $project] = $this->owner();
        $source = Source::factory()->create(['project_id' => $project->id]);
        Endpoint::factory()->create(['project_id' => $project->id, 'event_types' => null]);

        WebhookEvent::factory()->count(3)->create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'event_type' => 'payment.succeeded',
        ]);
        WebhookEvent::factory()->create([
            'project_id' => $project->id,
            'source_id' => $source->id,
            'event_type' => 'order.created',
        ]);

        $response = $this->actingAs($user)->post(route('events.bulk-replay.store'), [
            'type' => 'payment.succeeded',
            'limit' => 100,
        ]);

        $response->assertRedirect(route('events.index'));

        $this->assertSame(3, Delivery::query()->count());
        $this->assertSame(3, WebhookEvent::query()->where('replay_count', 1)->count());
    }

    public function test_a_viewer_cannot_open_or_run_bulk_replay(): void
    {
        Queue::fake();

        [$user] = $this->owner(OrganizationRole::Viewer);

        $this->actingAs($user)->get(route('events.bulk-replay'))->assertForbidden();
        $this->actingAs($user)->post(route('events.bulk-replay.store'), [])->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Project}
     */
    private function owner(OrganizationRole $role = OrganizationRole::Owner): array
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $organization->id]);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => $role->value]);

        return [$user, $project];
    }
}
