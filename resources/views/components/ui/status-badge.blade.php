@props(['status'])

@php
    $isEnum = $status instanceof \App\Enums\DeliveryStatus || $status instanceof \App\Enums\WebhookEventStatus;
    $label = $isEnum ? $status->label() : ucfirst((string) $status);
    $classes = $isEnum
        ? $status->badgeClasses()
        : 'bg-slate-500/10 text-slate-300 ring-slate-500/30';
    $dot = $isEnum ? $status->dotClasses() : 'bg-slate-400';
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset '.$classes]) }}>
    <span class="size-1.5 rounded-full {{ $dot }}"></span>
    {{ $label }}
</span>
