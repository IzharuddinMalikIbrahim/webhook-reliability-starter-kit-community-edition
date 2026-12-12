<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Endpoint;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_viewer_can_read_but_not_mutate(): void
    {
        [$user, $organization, $project] = $this->member(OrganizationRole::Viewer);

        Endpoint::factory()->create(['project_id' => $project->id]);

        $this->actingAs($user)->get(route('endpoints.index'))->assertOk();
        $this->actingAs($user)->get(route('organization.show'))->assertOk();

        $this->actingAs($user)->post(route('endpoints.store'), $this->endpointPayload())->assertForbidden();
        $this->actingAs($user)->post(route('sources.store'), [
            'name' => 'Blocked Source',
            'provider' => 'custom',
            'is_active' => '1',
        ])->assertForbidden();
        $this->actingAs($user)->post(route('organization.projects.store'), ['name' => 'Blocked'])->assertForbidden();
        $this->actingAs($user)->post(route('organization.api-keys.store'), ['name' => 'Blocked'])->assertForbidden();

        $this->assertDatabaseCount('endpoints', 1);
        $this->assertDatabaseCount('api_keys', 0);
    }

    public function test_a_developer_can_manage_events_but_not_endpoints(): void
    {
        [$user, , $project] = $this->member(OrganizationRole::Developer);

        Source::factory()->create(['project_id' => $project->id]);
        Endpoint::factory()->create(['project_id' => $project->id, 'event_types' => null]);

        $this->actingAs($user)->get(route('simulator.index'))->assertOk();
        $this->actingAs($user)->post(route('endpoints.store'), $this->endpointPayload())->assertForbidden();
        $this->actingAs($user)->post(route('organization.members.store'), [
            'email' => $user->email,
            'role' => OrganizationRole::Viewer->value,
        ])->assertForbidden();
    }

    public function test_an_owner_can_manage_everything(): void
    {
        [$user, , $project] = $this->member(OrganizationRole::Owner);

        $response = $this->actingAs($user)->post(route('endpoints.store'), $this->endpointPayload());

        $response->assertRedirect(route('endpoints.index'));
        $this->assertDatabaseCount('endpoints', 1);

        $this->actingAs($user)
            ->post(route('organization.api-keys.store'), ['name' => 'Owner key'])
            ->assertRedirect(route('organization.show'));

        $this->assertDatabaseCount('api_keys', 1);
    }

    public function test_the_last_owner_cannot_be_demoted_or_removed(): void
    {
        [$user, $organization, $project] = $this->member(OrganizationRole::Owner);

        $this->actingAs($user)
            ->patch(route('organization.members.update', $user), ['role' => OrganizationRole::Viewer->value])
            ->assertSessionHasErrors('role');

        $this->actingAs($user)
            ->delete(route('organization.members.destroy', $user))
            ->assertSessionHasErrors('role');

        $this->assertSame(OrganizationRole::Owner, $user->fresh()->roleIn($organization));
    }

    /**
     * @return array<string, mixed>
     */
    private function endpointPayload(): array
    {
        return [
            'name' => 'New Receiver',
            'url' => 'https://receiver.test/webhooks',
            'max_attempts' => 5,
            'timeout_seconds' => 10,
            'queue_priority' => 'normal',
            'max_requests_per_second' => 10,
            'max_concurrent_requests' => 10,
            'circuit_failure_threshold' => 5,
            'circuit_cooldown_seconds' => 60,
            'ordering_key_path' => 'data.order_id',
            'is_active' => '1',
        ];
    }

    /**
     * @return array{0: User, 1: Organization, 2: Project}
     */
    private function member(OrganizationRole $role): array
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $organization->id]);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => $role->value]);

        return [$user, $organization, $project];
    }
}
