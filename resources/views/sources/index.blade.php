<x-layouts.app title="Sources">
    <x-ui.page-header
        eyebrow="Configure"
        title="Webhook sources"
        description="Each source is an inbound endpoint with its own signing secret and idempotency scope."
    >
        <a href="{{ route('sources.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-indigo-500 px-3.5 py-2 text-sm font-semibold text-white shadow-lg shadow-indigo-900/30 transition hover:bg-indigo-400">
            <x-ui.icon name="plus" class="size-4" />
            New source
        </a>
    </x-ui.page-header>

    @if ($sources->isEmpty())
        <div class="mt-7">
            <x-ui.empty-state
                title="No webhook sources yet"
                description="Create a source to get an inbound URL and a signing secret for your provider."
                icon="inbox"
            >
                <a href="{{ route('sources.create') }}" class="inline-flex items-center gap-2 rounded-lg bg-indigo-500 px-3 py-2 text-xs font-medium text-white">Create your first source</a>
            </x-ui.empty-state>
        </div>
    @else
        <div class="mt-7 grid grid-cols-1 gap-4 xl:grid-cols-2">
            @foreach ($sources as $source)
                <article class="flex flex-col rounded-2xl border border-white/5 bg-slate-900/60 p-5 shadow-xl shadow-black/10 transition hover:border-white/10">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h2 class="truncate text-base font-semibold text-white">{{ $source->name }}</h2>
                                @if ($source->is_active)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-400/10 px-2 py-0.5 text-[10px] font-medium text-emerald-300 ring-1 ring-inset ring-emerald-400/20">
                                        <span class="size-1.5 rounded-full bg-emerald-400"></span> Active
                                    </span>
                                @else
                                    <span class="rounded-full bg-slate-500/10 px-2 py-0.5 text-[10px] font-medium text-slate-400 ring-1 ring-inset ring-slate-500/20">Paused</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-slate-500">{{ $source->provider ? ucfirst($source->provider) : 'Custom provider' }} · {{ $source->description ?: 'No description' }}</p>
                        </div>
                        <a href="{{ route('sources.edit', $source) }}" class="rounded-lg border border-white/10 p-2 text-slate-400 transition hover:border-white/20 hover:text-white" title="Edit source">
                            <x-ui.icon name="code" class="size-4" />
                        </a>
                    </div>

                    <div class="mt-4 flex items-center gap-2 rounded-xl border border-white/5 bg-slate-950/50 py-2 pl-3 pr-1.5">
                        <code class="min-w-0 flex-1 truncate text-[11px] text-slate-400">{{ route('webhooks.inbound', $source) }}</code>
                        <button type="button"
                                data-copy="#source-url-{{ $source->id }}"
                                class="inline-flex shrink-0 items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium text-slate-400 transition hover:bg-white/5 hover:text-white">
                            <x-ui.icon name="copy" class="size-3.5" />
                            Copy
                        </button>
                        <input id="source-url-{{ $source->id }}" type="hidden" value="{{ route('webhooks.inbound', $source) }}">
                    </div>

                    <div class="mt-4 grid grid-cols-3 gap-3 border-t border-white/5 pt-4 text-center">
                        <div>
                            <p class="text-lg font-semibold text-white">{{ number_format($source->events_count) }}</p>
                            <p class="text-[10px] uppercase tracking-wider text-slate-500">Events</p>
                        </div>
                        <div>
                            <p class="text-lg font-semibold text-white">{{ number_format($source->duplicate_events_count) }}</p>
                            <p class="text-[10px] uppercase tracking-wider text-slate-500">With dupes</p>
                        </div>
                        <div>
                            <p class="text-lg font-semibold text-white">{{ $source->last_event_at?->diffForHumans(short: true) ?? '—' }}</p>
                            <p class="text-[10px] uppercase tracking-wider text-slate-500">Last event</p>
                        </div>
                    </div>

                    <div class="mt-4 flex items-center justify-between gap-2">
                        <span class="truncate font-mono text-[10px] text-slate-600">Header: {{ $source->signatureHeaderName() }}</span>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('sources.show', $source) }}" class="inline-flex items-center gap-1 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                                Test console
                            </a>
                            <a href="{{ route('events.index', ['source' => $source->id]) }}" class="inline-flex items-center gap-1 rounded-lg border border-white/10 px-2.5 py-1.5 text-[11px] font-medium text-slate-300 transition hover:border-white/20 hover:text-white">
                                Events
                            </a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</x-layouts.app>
