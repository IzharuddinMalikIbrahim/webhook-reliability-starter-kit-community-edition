@props(['label', 'value', 'hint' => null, 'icon' => null, 'tone' => 'indigo'])

@php
    $tones = [
        'indigo' => 'from-indigo-500/20 to-indigo-500/0 text-indigo-300 ring-indigo-400/20',
        'emerald' => 'from-emerald-500/20 to-emerald-500/0 text-emerald-300 ring-emerald-400/20',
        'amber' => 'from-amber-500/20 to-amber-500/0 text-amber-300 ring-amber-400/20',
        'rose' => 'from-rose-500/20 to-rose-500/0 text-rose-300 ring-rose-400/20',
        'sky' => 'from-sky-500/20 to-sky-500/0 text-sky-300 ring-sky-400/20',
    ];
    $toneClasses = $tones[$tone] ?? $tones['indigo'];
@endphp

<div class="relative overflow-hidden rounded-2xl border border-white/5 bg-slate-900/60 p-5 shadow-xl shadow-black/10">
    <div class="pointer-events-none absolute -right-8 -top-10 size-32 rounded-full bg-gradient-to-b {{ $toneClasses }} blur-2xl"></div>

    <div class="relative flex items-start justify-between gap-4">
        <div>
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">{{ $label }}</p>
            <p class="mt-2 text-2xl font-semibold tracking-tight text-white">{{ $value }}</p>
            @if ($hint)
                <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
            @endif
        </div>

        @if ($icon)
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white/5 ring-1 ring-inset {{ $toneClasses }}">
                <x-ui.icon :name="$icon" class="size-5" />
            </span>
        @endif
    </div>
</div>
