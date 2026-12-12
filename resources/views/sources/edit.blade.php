<x-layouts.app title="Edit source">
    <x-ui.page-header
        eyebrow="Configure"
        title="Edit {{ $source->name }}"
        description="Rotate the signing secret or pause the inbound endpoint at any time."
    />

    <div class="mt-7 space-y-6">
        <form method="POST" action="{{ route('sources.update', $source) }}" class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            @csrf
            @method('PUT')
            @include('sources._form', ['source' => $source])
        </form>

        <div class="rounded-2xl border border-rose-400/10 bg-rose-400/[0.03] p-6">
            <h2 class="text-sm font-semibold text-rose-200">Danger zone</h2>
            <p class="mt-1 text-xs text-slate-400">Deleting this source removes its inbound URL. Historic events are kept without a source.</p>
            <form method="POST" action="{{ route('sources.destroy', $source) }}" class="mt-4" onsubmit="return confirm('Delete this webhook source?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-rose-400/20 bg-rose-400/10 px-3 py-2 text-xs font-medium text-rose-200 transition hover:bg-rose-400/20">
                    Delete source
                </button>
            </form>
        </div>
    </div>
</x-layouts.app>
