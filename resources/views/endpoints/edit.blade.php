<x-layouts.app title="Edit endpoint">
    <x-ui.page-header
        eyebrow="Configure"
        title="Edit {{ $endpoint->name }}"
        description="Changes apply to new deliveries. In-flight retries keep their current attempt limit."
    />

    <div class="mt-7 space-y-6">
        <form method="POST" action="{{ route('endpoints.update', $endpoint) }}" class="rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
            @csrf
            @method('PUT')
            @include('endpoints._form', ['endpoint' => $endpoint])
        </form>

        <div class="rounded-2xl border border-rose-400/10 bg-rose-400/[0.03] p-6">
            <h2 class="text-sm font-semibold text-rose-200">Danger zone</h2>
            <p class="mt-1 text-xs text-slate-400">Deleting this endpoint also removes its delivery history.</p>
            <form method="POST" action="{{ route('endpoints.destroy', $endpoint) }}" class="mt-4" onsubmit="return confirm('Delete this endpoint and its deliveries?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-rose-400/20 bg-rose-400/10 px-3 py-2 text-xs font-medium text-rose-200 transition hover:bg-rose-400/20">
                    Delete endpoint
                </button>
            </form>
        </div>
    </div>
</x-layouts.app>
