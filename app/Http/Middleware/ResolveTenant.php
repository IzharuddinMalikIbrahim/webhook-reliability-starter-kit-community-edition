<?php

namespace App\Http\Middleware;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultTenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $organization = $this->resolveOrganization($request, $user);
        $project = $this->resolveProject($request, $organization);
        $role = $user->roleIn($organization);

        app(TenantContext::class)->set($organization, $project, $role);

        $request->session()->put([
            'tenant.organization_id' => $organization->id,
            'tenant.project_id' => $project->id,
        ]);

        view()->share('tenantOrganization', $organization);
        view()->share('tenantProject', $project);
        view()->share('tenantRole', $role);

        $organizations = $user->organizations()->with('projects')->orderBy('name')->get();

        view()->share('tenantOrganizations', $organizations);
        view()->share('tenantProjects', $organization->projects()->orderBy('name')->get());
        view()->share('tenantSwitcherPairs', $organizations->flatMap(
            fn (Organization $memberOrganization) => $memberOrganization->projects->map(fn (Project $memberProject): array => [
                'value' => $memberOrganization->id.':'.$memberProject->id,
                'label' => $memberOrganization->name.' · '.$memberProject->name,
            ]),
        ));

        return $next($request);
    }

    private function resolveOrganization(Request $request, User $user): Organization
    {
        $organizations = $user->organizations()->orderBy('name');

        $selected = $request->session()->get('tenant.organization_id')
            ?? session('tenant.organization_id');

        $organization = $selected !== null
            ? (clone $organizations)->whereKey($selected)->first()
            : null;

        $organization ??= $organizations->first();

        if ($organization !== null) {
            return $organization;
        }

        if (! app()->environment(['local', 'testing'])) {
            abort(403, 'You do not belong to any organization yet. Ask an owner for an invite.');
        }

        [$organization] = DefaultTenant::ensure();

        $user->organizations()->syncWithoutDetaching([
            $organization->id => ['role' => OrganizationRole::Owner->value],
        ]);

        return $organization;
    }

    private function resolveProject(Request $request, Organization $organization): Project
    {
        $projects = $organization->projects()->orderBy('name');

        $selected = $request->session()->get('tenant.project_id')
            ?? session('tenant.project_id');

        $project = $selected !== null
            ? (clone $projects)->whereKey($selected)->first()
            : null;

        $project ??= $projects->first();

        if ($project !== null) {
            return $project;
        }

        return $organization->projects()->create([
            'name' => 'Default Project',
            'slug' => 'default-project',
            'description' => 'Created automatically for this organization.',
        ]);
    }
}
