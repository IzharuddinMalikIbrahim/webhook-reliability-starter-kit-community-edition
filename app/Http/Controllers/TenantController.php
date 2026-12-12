<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    public function switch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tenant' => ['required', 'string', 'regex:/^\d+:\d+$/'],
        ]);

        [$organizationId, $projectId] = array_map('intval', explode(':', $validated['tenant']));

        $user = $request->user();

        $organization = $user->organizations()
            ->whereKey($organizationId)
            ->first();

        if ($organization === null) {
            abort(403, 'You do not belong to that organization.');
        }

        $project = Project::query()
            ->where('organization_id', $organization->id)
            ->whereKey($projectId)
            ->first();

        if ($project === null) {
            abort(403, 'That project does not belong to the selected organization.');
        }

        $request->session()->put([
            'tenant.organization_id' => $organization->id,
            'tenant.project_id' => $project->id,
        ]);

        return redirect()
            ->back(fallback: route('dashboard'))
            ->with('status', "Switched to {$organization->name} · {$project->name}.");
    }
}
