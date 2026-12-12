@props(['name', 'class' => 'size-5'])

<svg {{ $attributes->merge(['class' => $class]) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
    @switch($name)
        @case('grid')
            <rect x="3.5" y="3.5" width="7" height="7" rx="1.5" />
            <rect x="13.5" y="3.5" width="7" height="7" rx="1.5" />
            <rect x="3.5" y="13.5" width="7" height="7" rx="1.5" />
            <rect x="13.5" y="13.5" width="7" height="7" rx="1.5" />
            @break
        @case('bolt')
            <path stroke-linecap="round" stroke-linejoin="round" d="M13 2.5 4.5 13.5H11l-1 8 8.5-11H12l1-8Z" />
            @break
        @case('send')
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 3 10.5 13.5M21 3l-6.75 18-3.75-8.25L2.25 9 21 3Z" />
            @break
        @case('alert')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 3.5h.01M10.29 3.86 2.82 17a2 2 0 0 0 1.71 3h14.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
            @break
        @case('inbox')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.5h4l1.5 3h7l1.5-3h4M3 13.5 5.4 5.6A2 2 0 0 1 7.32 4h9.36a2 2 0 0 1 1.92 1.6L21 13.5V18a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4.5Z" />
            @break
        @case('broadcast')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 12h.01M8.5 8.5a5 5 0 0 0 0 7m7-7a5 5 0 0 1 0 7M5.5 5.5a9 9 0 0 0 0 13m13-13a9 9 0 0 1 0 13" />
            @break
        @case('book')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.5A6 6 0 0 0 6 4H3v15h3a5 5 0 0 1 6 2.5m0-15V21m0-14.5A6 6 0 0 1 18 4h3v15h-3a5 5 0 0 0-6 2.5" />
            @break
        @case('logout')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 9V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-3m2-4h8m0 0-3-3m3 3-3 3" />
            @break
        @case('plus')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
            @break
        @case('refresh')
            <path stroke-linecap="round" stroke-linejoin="round" d="M20 11a8 8 0 1 0-2.34 5.66M20 4v7h-7" />
            @break
        @case('copy')
            <rect x="9" y="9" width="11" height="11" rx="2" />
            <path stroke-linecap="round" d="M15 5.5V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h.5" />
            @break
        @case('arrow-right')
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m0 0-5-5m5 5-5 5" />
            @break
        @case('check')
            <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2" />
            @break
        @case('shield')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.5c0 4.5 3 8 7.5 9.5 4.5-1.5 7.5-5 7.5-9.5V6L12 3Z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4" />
            @break
        @case('external')
            <path stroke-linecap="round" stroke-linejoin="round" d="M14 5h5v5m0-5-7 7M19 14v5H5V5h5" />
            @break
        @case('pulse')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12h4l2-5 4 10 2-5h6" />
            @break
        @case('power')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v9m5.66-6.66a9 9 0 1 1-11.32 0" />
            @break
        @case('code')
            <path stroke-linecap="round" stroke-linejoin="round" d="m8 7-5 5 5 5m8-10 5 5-5 5M14 4l-4 16" />
            @break
        @default
            <circle cx="12" cy="12" r="9" />
    @endswitch
</svg>
