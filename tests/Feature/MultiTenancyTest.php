<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\ApiKey;
use App\Models\Delivery;
use App\Models\Endpoint;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Source;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiTenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_project_only_lists_its_own_sources(): void
    {
        [$user, , $projectA] = $this->tenantUser();
        [, , $projectB] = $this->tenantUser();

        $sourceA = Source::factory()->create(['project_id' => $projectA->id, 'name' => 'Alpha Source']);
        Source::factory()->create(['project_id' => $projectB->id, 'name' => 'Bravo Secret Source']);

        $response = $this->actingAs($user)->get(route('sources.index'));

        $response->assertOk();
        $response->assertSee('Alpha Source');
        $response->assertDontSee('Bravo Secret Source');
    }

    public function test_cross_project_models_are_not_reachable_by_route_binding(): void
    {
        [$user, , $projectA] = $this->tenantUser();
        [, , $projectB] = $this->tenantUser();

        $sourceB = Source::factory()->create(['project_id' => $projectB->id]);
        $endpointB = Endpoint::factory()->create(['project_id' => $projectB->id]);
        $eventB = WebhookEvent::factory()->create([
            'project_id' => $projectB->id,
            'source_id' => $sourceB->id,
        ]);
        $deliveryB = Delivery::factory()->create([
            'project_id' => $projectB->id,
            'webhook_event_id' => $eventB->id,
            'endpoint_id' => $endpointB->id,
        ]);

        $this->actingAs($user)->get(route('sources.show', $sourceB))->assertNotFound();
        $this->actingAs($user)->get(route('endpoints.show', $endpointB))->assertNotFound();
        $this->actingAs($user)->get(route('events.show', $eventB))->assertNotFound();
        $this->actingAs($user)->get(route('deliveries.show', $deliveryB))->assertNotFound();

        $this->assertSame($projectA->id, $projectA->id);
    }

    public function test_switching_projects_changes_visible_data(): void
    {
        $organization = Organization::factory()->create();
        $projectA = Project::factory()->create(['organization_id' => $organization->id, 'name' => 'Project A']);
        $projectB = Project::factory()->create(['organization_id' => $organization->id, 'name' => 'Project B']);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => OrganizationRole::Owner->value]);

        $sourceA = Source::factory()->create(['project_id' => $projectA->id, 'name' => 'Project A Source']);
        $sourceB = Source::factory()->create(['project_id' => $projectB->id, 'name' => 'Project B Source']);

        $this->actingAs($user)->get(route('sources.index'))->assertDontSee('Project B Source');

        $response = $this->actingAs($user)->post(route('tenant.switch'), [
            'tenant' => $organization->id.':'.$projectB->id,
        ]);

        $response->assertRedirect();

        $this->actingAs($user)->get(route('sources.show', $sourceB))->assertOk();
        $this->actingAs($user)->get(route('events.index'))->assertOk();
    }

    public function test_api_keys_are_scoped_to_their_organization_and_can_be_revoked(): void
    {
        [$user, $organization, $project] = $this->tenantUser();

        [$apiKey, $plaintext] = ApiKey::generate($organization, $project, $user, 'Deploy key');

        $this->assertStringStartsWith('hrk_', $plaintext);
        $this->assertSame($organization->id, $apiKey->organization_id);
        $this->assertTrue($apiKey->isActive());

        $resolved = ApiKey::findByPlaintext($plaintext);

        $this->assertNotNull($resolved);
        $this->assertSame($apiKey->id, $resolved->id);
        $this->assertNotNull($resolved->last_used_at);

        $apiKey->revoke();

        $this->assertNull(ApiKey::findByPlaintext($plaintext));
        $this->assertFalse($apiKey->fresh()->isActive());
    }

    /**
     * @return array{0: User, 1: Organization, 2: Project}
     */
    private function tenantUser(OrganizationRole $role = OrganizationRole::Owner): array
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $organization->id]);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => $role->value]);

        return [$user, $organization, $project];
    }
}
