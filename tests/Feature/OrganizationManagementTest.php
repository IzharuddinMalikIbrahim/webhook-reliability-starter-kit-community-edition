<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\ApiKey;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_organization_page_lists_projects_members_and_api_keys(): void
    {
        [$user, $organization, $project] = $this->owner();

        [$apiKey] = ApiKey::generate($organization, $project, $user, 'Visible key');

        $response = $this->actingAs($user)->get(route('organization.show'));

        $response->assertOk();
        $response->assertSee('Projects');
        $response->assertSee($project->name);
        $response->assertSee($user->email);
        $response->assertSee('Visible key');
        $response->assertSee('Create API key');
    }

    public function test_a_member_can_be_added_updated_and_removed(): void
    {
        [$user, $organization] = $this->owner();

        $teammate = User::factory()->create();

        $this->actingAs($user)->post(route('organization.members.store'), [
            'email' => $teammate->email,
            'role' => OrganizationRole::Developer->value,
        ])->assertRedirect(route('organization.show'));

        $this->assertSame(OrganizationRole::Developer, $teammate->fresh()->roleIn($organization));

        $this->actingAs($user)->post(route('organization.members.store'), [
            'email' => $teammate->email,
            'role' => OrganizationRole::Viewer->value,
        ])->assertSessionHasErrors('email');

        $this->actingAs($user)->patch(route('organization.members.update', $teammate), [
            'role' => OrganizationRole::Admin->value,
        ])->assertRedirect(route('organization.show'));

        $this->assertSame(OrganizationRole::Admin, $teammate->fresh()->roleIn($organization));

        $this->actingAs($user)->delete(route('organization.members.destroy', $teammate))
            ->assertRedirect(route('organization.show'));

        $this->assertNull($teammate->fresh()->roleIn($organization));
    }

    public function test_projects_can_be_created_and_deleted_but_not_the_last_one(): void
    {
        [$user, $organization, $project] = $this->owner();

        $this->actingAs($user)->post(route('organization.projects.store'), [
            'name' => 'Staging',
            'description' => 'Pre-production traffic.',
        ])->assertRedirect(route('organization.show'));

        $staging = $organization->projects()->where('slug', 'staging')->firstOrFail();
        $this->assertNotSame($project->id, $staging->id);

        $this->actingAs($user)->delete(route('organization.projects.destroy', $staging))
            ->assertRedirect(route('organization.show'));

        $this->assertDatabaseMissing('projects', ['id' => $staging->id]);

        $this->actingAs($user)->delete(route('organization.projects.destroy', $project))
            ->assertSessionHasErrors('project');

        $this->assertDatabaseHas('projects', ['id' => $project->id]);
    }

    public function test_an_api_key_can_be_created_and_revoked(): void
    {
        [$user, $organization, $project] = $this->owner();

        $response = $this->actingAs($user)->post(route('organization.api-keys.store'), [
            'name' => 'CI key',
            'project_id' => $project->id,
        ]);

        $response->assertRedirect(route('organization.show'));
        $response->assertSessionHas('api_key_secret');

        $apiKey = ApiKey::query()->where('name', 'CI key')->firstOrFail();

        $this->assertSame($organization->id, $apiKey->organization_id);
        $this->assertSame($project->id, $apiKey->project_id);
        $this->assertTrue($apiKey->isActive());

        $this->actingAs($user)->delete(route('organization.api-keys.destroy', $apiKey))
            ->assertRedirect(route('organization.show'));

        $this->assertFalse($apiKey->fresh()->isActive());
    }

    /**
     * @return array{0: User, 1: Organization, 2: Project}
     */
    private function owner(): array
    {
        $organization = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $organization->id]);

        $user = User::factory()->create();
        $organization->members()->attach($user->id, ['role' => OrganizationRole::Owner->value]);

        return [$user, $organization, $project];
    }
}
