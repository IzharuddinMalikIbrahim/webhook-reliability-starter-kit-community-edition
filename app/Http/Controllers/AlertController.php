<?php

namespace App\Http\Controllers;

use App\Models\AlertChannel;
use App\Models\AlertRule;
use App\Services\AlertService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AlertController extends Controller
{
    public function index(TenantContext $tenant): View
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        $rules = $organization->alertRules()->with('project')->latest()->get();
        $channels = $organization->alertChannels()->with('project')->latest()->get();
        $notifications = $organization->alertNotifications()
            ->with(['rule:id,name', 'project:id,name'])
            ->latest('triggered_at')
            ->limit(25)
            ->get();

        return view('alerts.index', [
            'organization' => $organization,
            'rules' => $rules,
            'channels' => $channels,
            'notifications' => $notifications,
            'projects' => $organization->projects()->orderBy('name')->get(),
            'metrics' => AlertRule::METRICS,
            'comparisons' => AlertRule::COMPARISONS,
            'severities' => AlertRule::SEVERITIES,
            'channelTypes' => AlertChannel::TYPES,
            'windows' => ['1h' => 'Last hour', '24h' => 'Last 24 hours', '7d' => 'Last 7 days', '30d' => 'Last 30 days'],
        ]);
    }

    public function storeRule(Request $request, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        $validated = $this->validateRule($request, $organization->id);

        $organization->alertRules()->create($validated);

        return redirect()->route('alerts.index')->with('status', 'Alert rule created.');
    }

    public function updateRule(Request $request, AlertRule $rule, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null || $rule->organization_id !== $organization->id, 404);

        $validated = $this->validateRule($request, $organization->id);

        $rule->update($validated);

        return redirect()->route('alerts.index')->with('status', 'Alert rule updated.');
    }

    public function destroyRule(AlertRule $rule, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null || $rule->organization_id !== $organization->id, 404);

        $rule->delete();

        return redirect()->route('alerts.index')->with('status', 'Alert rule deleted.');
    }

    public function storeChannel(Request $request, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(AlertChannel::TYPES)],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('organization_id', $organization->id)],
            'config.url' => ['nullable', 'url', 'max:2048'],
            'config.to' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);

        $type = $validated['type'];
        $config = array_filter($validated['config'] ?? [], static fn ($value) => filled($value));

        if (in_array($type, ['webhook', 'slack'], true) && blank($config['url'] ?? null)) {
            return back()->withErrors(['config.url' => 'A URL is required for webhook and Slack channels.'])->withInput();
        }

        if ($type === 'mail' && blank($config['to'] ?? null)) {
            return back()->withErrors(['config.to' => 'At least one email recipient is required.'])->withInput();
        }

        $organization->alertChannels()->create([
            'project_id' => $validated['project_id'] ?? null,
            'name' => $validated['name'],
            'type' => $type,
            'config' => $config ?: null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('alerts.index')->with('status', 'Alert channel created.');
    }

    public function destroyChannel(AlertChannel $channel, TenantContext $tenant): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null || $channel->organization_id !== $organization->id, 404);

        $channel->delete();

        return redirect()->route('alerts.index')->with('status', 'Alert channel deleted.');
    }

    public function testChannel(AlertChannel $channel, TenantContext $tenant, AlertService $alerts): RedirectResponse
    {
        $organization = $tenant->organization();

        abort_if($organization === null || $channel->organization_id !== $organization->id, 404);

        try {
            $alerts->testChannel($channel);

            return redirect()->route('alerts.index')->with('status', "Test alert sent through {$channel->name}.");
        } catch (\Throwable $exception) {
            return redirect()->route('alerts.index')->withErrors(['channel' => $exception->getMessage()]);
        }
    }

    public function evaluate(TenantContext $tenant, AlertService $alerts): RedirectResponse
    {
        abort_if($tenant->organization() === null, 403);

        $triggered = $alerts->evaluateAll();

        return redirect()->route('alerts.index')->with('status', $triggered > 0
            ? "Dispatched {$triggered} alert(s)."
            : 'No alert rules breached.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRule(Request $request, int $organizationId): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'metric' => ['required', Rule::in(AlertRule::METRICS)],
            'comparison' => ['required', Rule::in(AlertRule::COMPARISONS)],
            'threshold' => ['required', 'numeric'],
            'window' => ['nullable', Rule::in(['1h', '24h', '7d', '30d'])],
            'severity' => ['required', Rule::in(AlertRule::SEVERITIES)],
            'cooldown_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('organization_id', $organizationId)],
            'is_active' => ['boolean'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['project_id'] = $validated['project_id'] ?? null;
        $validated['window'] = $validated['window'] ?? null;

        return $validated;
    }
}
