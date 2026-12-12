@props(['title', 'description' => null, 'icon' => 'inbox'])

<div class="grid place-items-center rounded-2xl border border-dashed border-white/10 bg-slate-900/30 px-6 py-12 text-center">
    <span class="grid size-12 place-items-center rounded-2xl bg-white/5 text-slate-400 ring-1 ring-white/10">
        <x-ui.icon :name="$icon" class="size-6" />
    </span>
    <p class="mt-4 text-sm font-medium text-slate-200">{{ $title }}</p>
    @if ($description)
        <p class="mt-1 max-w-md text-sm text-slate-500">{{ $description }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
