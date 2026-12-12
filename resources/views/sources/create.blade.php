<x-layouts.app title="New source">
    <x-ui.page-header
        eyebrow="Configure"
        title="Create a webhook source"
        description="A source gives you an inbound URL, a signing secret, and a dedicated idempotency scope."
    />

    <form method="POST" action="{{ route('sources.store') }}" class="mt-7 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
        @csrf
        @include('sources._form', ['source' => null])
    </form>
</x-layouts.app>
