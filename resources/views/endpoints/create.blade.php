<x-layouts.app title="New endpoint">
    <x-ui.page-header
        eyebrow="Configure"
        title="Create a delivery endpoint"
        description="Every matching event is forwarded here. Failures are retried with the schedule you choose."
    />

    <form method="POST" action="{{ route('endpoints.store') }}" class="mt-7 rounded-2xl border border-white/5 bg-slate-900/60 p-6 shadow-xl shadow-black/10">
        @csrf
        @include('endpoints._form', ['endpoint' => null])
    </form>
</x-layouts.app>
