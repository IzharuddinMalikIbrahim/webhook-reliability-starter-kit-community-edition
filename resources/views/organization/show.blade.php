<x-layouts.app title="Organization">
    <x-ui.page-header
        eyebrow="Workspace"
        :title="$organization->name"
        :description="$organization->description ?: 'Organization settings, projects, members, and API keys.'"
    >
        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 ring-inset {{ $currentRole?->badgeClasses() }}">
            {{ $currentRole?->label() ?? 'No role' }}
        </span>
    </x-ui.page-header>

    @if (session('status'))
        <div class="mt-5 rounded-2xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mt-5 rounded-2xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($newApiKey)
        <div class="mt-5 rounded-2xl border border-amber-400/20 bg-amber-400/10 p-4 text-sm text-amber-100">
            <p class="font-medium">Copy your new API key now — it will not be shown again.</p>
            <pre class="mt-2 overflow-x-auto rounded-xl border border-amber-400/20 bg-slate-950/70 p-3 font-mono text-xs text-amber-200">{{ $newApiKey }}</pre>
        </div>
    @endif

    @php
        $usageBars = [
            ['key' => 'events', 'label' => 'Events', 'meta' => $usage['events']],
            ['key' => 'deliveries', 'label' => 'Deliveries', 'meta' => $usage['deliveries']],
            ['key' => 'projects', 'label' => 'Projects', 'meta' => $usage['projects']],
            ['key' => 'members', 'label' => 'Members', 'meta' => $usage['members']],
            ['key' => 'endpoints', 'label' => 'Endpoints', 'meta' => $usage['endpoints']],
        ];
        $usageTone = static fn (string $state): string => match ($state) {
            'exceeded' => 'bg-rose-400',
            'warning' => 'bg-amber-400',
            default => 'bg-emerald-400',
        };
    @endphp

    <section class="mt-6 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold text-white">Usage this month</h2>
                <p class="mt-0.5 text-xs text-slate-500">Period {{ $usage['period'] }} · quotas are enforced on ingest and fan-out.</p>
            </div>
            <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ number_format($usage['counters']['events_count']) }} events · {{ number_format($usage['counters']['deliveries_count']) }} deliveries</span>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
            @foreach ($usageBars as $bar)
                @php
                    $meta = $bar['meta'];
                @endphp
                <div class="rounded-xl border border-white/5 bg-slate-950/40 p-4">
                    <p class="text-[11px] font-medium uppercase tracking-wider text-slate-500">{{ $bar['label'] }}</p>
                    <p class="mt-1.5 text-lg font-semibold text-white">
                        {{ number_format($meta['used']) }}
                        <span class="text-xs font-normal text-slate-500">{{ $meta['quota'] !== null ? ' / '.number_format($meta['quota']) : ' / ∞' }}</span>
                    </p>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-800">
                        <div class="h-full rounded-full {{ $usageTone($meta['state']) }}" style="width: {{ min(100, $meta['percent'] ?? 0) }}%"></div>
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-500">
                        {{ $meta['percent'] !== null ? number_format($meta['percent'], 1).'% used' : 'Unlimited' }}
                    </p>
                </div>
            @endforeach
        </div>

        @can('manage-organization')
            <form method="POST" action="{{ route('organization.quotas.update') }}" class="mt-5 grid grid-cols-1 gap-3 border-t border-white/5 pt-5 sm:grid-cols-5">
                @csrf
                @method('PATCH')
                <div>
                    <label class="block text-[11px] font-medium text-slate-400">Monthly events</label>
                    <input name="monthly_event_quota" type="number" min="0" value="{{ old('monthly_event_quota', $organization->monthly_event_quota) }}" placeholder="Unlimited"
                           class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-400">Monthly deliveries</label>
                    <input name="monthly_delivery_quota" type="number" min="0" value="{{ old('monthly_delivery_quota', $organization->monthly_delivery_quota) }}" placeholder="Unlimited"
                           class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-400">Max projects</label>
                    <input name="max_projects" type="number" min="1" value="{{ old('max_projects', $organization->max_projects) }}" placeholder="Unlimited"
                           class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-400">Max members</label>
                    <input name="max_members" type="number" min="1" value="{{ old('max_members', $organization->max_members) }}" placeholder="Unlimited"
                           class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-400">Max endpoints</label>
                    <input name="max_endpoints" type="number" min="1" value="{{ old('max_endpoints', $organization->max_endpoints) }}" placeholder="Unlimited"
                           class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950/60 px-3 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                </div>
                <div class="sm:col-span-5">
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">Save quotas</button>
                </div>
            </form>
        @endcan
    </section>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Projects</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Isolated groups of sources, endpoints, and events.</p>
                </div>
                <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $projects->count() }}</span>
            </div>

            <div class="divide-y divide-white/5">
                @foreach ($projects as $project)
                    <div class="flex items-center justify-between gap-3 px-6 py-4">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-white">
                                {{ $project->name }}
                                @if ($project->id === $tenantProject->id)
                                    <span class="ml-1 rounded-full bg-indigo-400/10 px-2 py-0.5 text-[10px] font-medium text-indigo-300 ring-1 ring-inset ring-indigo-400/20">Current</span>
                                @endif
                            </p>
                            <p class="mt-0.5 truncate font-mono text-[11px] text-slate-500">{{ $project->slug }}</p>
                            <p class="mt-1 text-[11px] text-slate-500">{{ $project->sources_count }} sources · {{ $project->endpoints_count }} endpoints</p>
                        </div>
                        @can('manage-projects')
                            @if ($projects->count() > 1)
                                <form method="POST" action="{{ route('organization.projects.destroy', $project) }}" onsubmit="return confirm('Delete {{ $project->name }} and all of its data?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-400/20 px-2.5 py-1.5 text-[11px] font-medium text-rose-300 transition hover:bg-rose-400/10">Delete</button>
                                </form>
                            @endif
                        @endcan
                    </div>
                @endforeach
            </div>

            @can('manage-projects')
                <form method="POST" action="{{ route('organization.projects.store') }}" class="space-y-3 border-t border-white/5 px-6 py-5">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <input name="name" type="text" required placeholder="Project name" value="{{ old('name') }}"
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                        <input name="description" type="text" placeholder="Description (optional)"
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                    </div>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">
                        Create project
                    </button>
                </form>
            @endcan
        </section>

        <section class="overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
            <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
                <div>
                    <h2 class="text-base font-semibold text-white">Members &amp; roles</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Owner, Admin, Developer, and Viewer access levels.</p>
                </div>
                <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $members->count() }}</span>
            </div>

            <div class="divide-y divide-white/5">
                @foreach ($members as $member)
                    @php($memberRole = $member->roleIn($organization))
                    <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-4">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-white">{{ $member->name }} @if ($member->id === auth()->id())<span class="text-[10px] text-slate-500">(you)</span>@endif</p>
                            <p class="truncate text-[11px] text-slate-500">{{ $member->email }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-medium ring-1 ring-inset {{ $memberRole?->badgeClasses() }}">{{ $memberRole?->label() }}</span>
                            @can('manage-members')
                                <form method="POST" action="{{ route('organization.members.update', $member) }}" class="flex items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <select name="role" class="rounded-lg border border-white/10 bg-slate-950/60 px-2 py-1 text-xs text-white focus:border-indigo-400 focus:outline-none">
                                        @foreach ($roles as $role)
                                            <option value="{{ $role->value }}" @selected($memberRole === $role)>{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="rounded-lg border border-white/10 px-2 py-1 text-[11px] text-slate-300 transition hover:bg-white/5">Save</button>
                                </form>
                                <form method="POST" action="{{ route('organization.members.destroy', $member) }}" onsubmit="return confirm('Remove {{ $member->name }} from {{ $organization->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-400/20 px-2 py-1 text-[11px] font-medium text-rose-300 transition hover:bg-rose-400/10">Remove</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                @endforeach
            </div>

            @can('manage-members')
                <form method="POST" action="{{ route('organization.members.store') }}" class="space-y-3 border-t border-white/5 px-6 py-5">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1.6fr_1fr]">
                        <input name="email" type="email" required placeholder="member@example.com" value="{{ old('email') }}"
                               class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                        <select name="role" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                            @foreach ($roles as $role)
                                <option value="{{ $role->value }}" @selected($role->value === 'developer')>{{ $role->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <p class="text-[11px] text-slate-500">The user must already have an account. Roles: {{ collect($roles)->map->label()->join(', ') }}.</p>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">
                        Add member
                    </button>
                </form>
            @endcan
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 shadow-xl shadow-black/10">
        <div class="flex items-center justify-between gap-3 border-b border-white/5 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-white">API keys</h2>
                <p class="mt-0.5 text-xs text-slate-500">Organization and project scoped keys for programmatic access.</p>
            </div>
            <span class="rounded-full bg-white/5 px-2.5 py-1 text-[11px] text-slate-400">{{ $apiKeys->count() }}</span>
        </div>

        @if ($apiKeys->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No API keys yet" description="Create a key to authenticate server-to-server requests." icon="shield" />
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-white/[0.02] text-[11px] uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3 font-medium">Name</th>
                            <th class="px-4 py-3 font-medium">Scope</th>
                            <th class="px-4 py-3 font-medium">Prefix</th>
                            <th class="px-4 py-3 font-medium">Status</th>
                            <th class="px-4 py-3 font-medium">Last used</th>
                            <th class="px-6 py-3 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($apiKeys as $apiKey)
                            <tr>
                                <td class="px-6 py-3.5 text-slate-200">{{ $apiKey->name }}</td>
                                <td class="px-4 py-3.5 text-slate-400">{{ $apiKey->project?->name ?? 'All projects' }}</td>
                                <td class="px-4 py-3.5 font-mono text-[11px] text-slate-400">{{ $apiKey->mask() }}</td>
                                <td class="px-4 py-3.5">
                                    @if ($apiKey->isActive())
                                        <span class="rounded-full bg-emerald-400/10 px-2 py-0.5 text-[10px] font-medium text-emerald-300 ring-1 ring-inset ring-emerald-400/20">Active</span>
                                    @else
                                        <span class="rounded-full bg-rose-400/10 px-2 py-0.5 text-[10px] font-medium text-rose-300 ring-1 ring-inset ring-rose-400/20">{{ $apiKey->isRevoked() ? 'Revoked' : 'Expired' }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-[11px] text-slate-500">{{ $apiKey->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                                <td class="px-6 py-3.5 text-right">
                                    @can('manage-api-keys')
                                        @if ($apiKey->isActive())
                                            <form method="POST" action="{{ route('organization.api-keys.destroy', $apiKey) }}" onsubmit="return confirm('Revoke {{ $apiKey->name }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded-lg border border-rose-400/20 px-2.5 py-1.5 text-[11px] font-medium text-rose-300 transition hover:bg-rose-400/10">Revoke</button>
                                            </form>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @can('manage-api-keys')
            <form method="POST" action="{{ route('organization.api-keys.store') }}" class="space-y-3 border-t border-white/5 px-6 py-5">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <input name="name" type="text" required placeholder="Key name (e.g. CI pipeline)" value="{{ old('name') }}"
                           class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white placeholder:text-slate-600 focus:border-indigo-400 focus:outline-none">
                    <select name="project_id" class="w-full rounded-xl border border-white/10 bg-slate-950/60 px-3.5 py-2 text-sm text-white focus:border-indigo-400 focus:outline-none">
                        <option value="">All projects</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-indigo-400">
                    Create API key
                </button>
            </form>
        @endcan
    </section>
</x-layouts.app>
