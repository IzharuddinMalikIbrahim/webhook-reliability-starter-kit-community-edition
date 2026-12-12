<?php

namespace App\Http\Controllers;

use App\Enums\OrganizationRole;
use App\Models\ApiKey;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Services\UsageQuotaService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrganizationController extends Controller
{
    public function show(Request $request, TenantContext $tenant, UsageQuotaService $usage): View
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        $members = $organization->members()
            ->orderBy('name')
            ->get();

        $projects = $organization->projects()
            ->withCount(['sources', 'endpoints'])
            ->orderBy('name')
            ->get();

        $apiKeys = $organization->apiKeys()
            ->with(['project', 'creator'])
            ->latest()
            ->get();

        return view('organization.show', [
            'organization' => $organization,
            'members' => $members,
            'projects' => $projects,
            'apiKeys' => $apiKeys,
            'roles' => OrganizationRole::cases(),
            'currentRole' => $tenant->role(),
            'usage' => $usage->summary($organization),
            'newApiKey' => $request->session()->get('api_key_secret'),
        ]);
    }

    public function storeProject(Request $request, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        if ($organization->max_projects !== null && $organization->projects()->count() >= $organization->max_projects) {
            return redirect()
                ->route('organization.show')
                ->withErrors(['name' => 'This organization reached its project limit.']);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $project = $organization->projects()->create([
            'name' => $validated['name'],
            'slug' => Project::generateUniqueSlug($organization, $validated['name']),
            'description' => $validated['description'] ?? null,
        ]);

        return redirect()
            ->route('organization.show')
            ->with('status', "Project {$project->name} created.");
    }

    public function destroyProject(Project $project, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null || $project->organization_id !== $organization->id, 404);

        if ($organization->projects()->count() <= 1) {
            return redirect()
                ->route('organization.show')
                ->withErrors(['project' => 'An organization must keep at least one project.']);
        }

        $project->delete();

        return redirect()
            ->route('organization.show')
            ->with('status', 'Project deleted.');
    }

    public function storeMember(Request $request, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        if ($organization->max_members !== null && $organization->members()->count() >= $organization->max_members) {
            return redirect()
                ->route('organization.show')
                ->withErrors(['email' => 'This organization reached its member limit.']);
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'role' => ['required', Rule::enum(OrganizationRole::class)],
        ]);

        $user = User::query()->where('email', $validated['email'])->firstOrFail();

        if ($user->belongsToOrganization($organization)) {
            return redirect()
                ->route('organization.show')
                ->withErrors(['email' => 'That user is already a member of this organization.']);
        }

        $organization->members()->attach($user->id, ['role' => $validated['role']]);

        return redirect()
            ->route('organization.show')
            ->with('status', "{$user->name} added as {$validated['role']}.");
    }

    public function updateMember(Request $request, User $user, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        $validated = $request->validate([
            'role' => ['required', Rule::enum(OrganizationRole::class)],
        ]);

        if (! $user->belongsToOrganization($organization)) {
            abort(404);
        }

        if ($this->wouldRemoveLastOwner($organization, $user, $validated['role'])) {
            return redirect()
                ->route('organization.show')
                ->withErrors(['role' => 'The organization must keep at least one owner.']);
        }

        $organization->members()->updateExistingPivot($user->id, ['role' => $validated['role']]);

        return redirect()
            ->route('organization.show')
            ->with('status', "{$user->name} is now {$validated['role']}.");
    }

    public function destroyMember(User $user, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        if (! $user->belongsToOrganization($organization)) {
            abort(404);
        }

        if ($this->wouldRemoveLastOwner($organization, $user, null)) {
            return redirect()
                ->route('organization.show')
                ->withErrors(['role' => 'The organization must keep at least one owner.']);
        }

        $organization->members()->detach($user->id);

        return redirect()
            ->route('organization.show')
            ->with('status', "{$user->name} removed from the organization.");
    }

    public function storeApiKey(Request $request, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'project_id' => [
                'nullable',
                'integer',
                Rule::exists('projects', 'id')->where('organization_id', $organization->id),
            ],
            'abilities' => ['nullable', 'array'],
            'abilities.*' => ['string', 'max:60'],
        ]);

        $projectId = $validated['project_id'] ?? null;

        $project = $projectId !== null
            ? $organization->projects()->whereKey($projectId)->first()
            : null;

        [$apiKey, $plaintext] = ApiKey::generate(
            $organization,
            $project,
            $request->user(),
            $validated['name'],
            $validated['abilities'] ?? [],
        );

        return redirect()
            ->route('organization.show')
            ->with('status', "API key {$apiKey->name} created.")
            ->with('api_key_secret', $plaintext);
    }

    public function destroyApiKey(ApiKey $apiKey, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null || $apiKey->organization_id !== $organization->id, 404);

        $apiKey->revoke();

        return redirect()
            ->route('organization.show')
            ->with('status', "API key {$apiKey->name} revoked.");
    }

    public function updateQuotas(Request $request, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        $validated = $request->validate([
            'monthly_event_quota' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'monthly_delivery_quota' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'max_projects' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'max_members' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'max_endpoints' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        $organization->update([
            'monthly_event_quota' => $validated['monthly_event_quota'] ?? null,
            'monthly_delivery_quota' => $validated['monthly_delivery_quota'] ?? null,
            'max_projects' => $validated['max_projects'] ?? null,
            'max_members' => $validated['max_members'] ?? null,
            'max_endpoints' => $validated['max_endpoints'] ?? null,
        ]);

        return redirect()->route('organization.show')->with('status', 'Usage quotas updated.');
    }

    private function wouldRemoveLastOwner(Organization $organization, User $user, ?string $newRole): bool
    {
        $currentRole = $user->roleIn($organization);

        if ($currentRole !== OrganizationRole::Owner) {
            return false;
        }

        if ($newRole === OrganizationRole::Owner->value) {
            return false;
        }

        $owners = $organization->members()
            ->wherePivot('role', OrganizationRole::Owner->value)
            ->count();

        return $owners <= 1;
    }
}
