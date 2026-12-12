@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? $title.' · HookRelay' : 'HookRelay · Webhook Reliability Starter Kit' }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-full bg-slate-950 text-slate-200 antialiased">
        <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
            <div class="absolute -left-40 -top-40 size-[32rem] rounded-full bg-indigo-600/10 blur-[120px]"></div>
            <div class="absolute -bottom-56 right-0 size-[28rem] rounded-full bg-emerald-500/5 blur-[120px]"></div>
        </div>

        @php
            $primaryNav = [
                ['label' => 'Dashboard', 'route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'grid'],
                ['label' => 'Health', 'route' => 'health.index', 'match' => 'health.*', 'icon' => 'pulse'],
                ['label' => 'Events', 'route' => 'events.index', 'match' => 'events.*', 'icon' => 'bolt'],
                ['label' => 'Deliveries', 'route' => 'deliveries.index', 'match' => 'deliveries.*', 'icon' => 'send'],
                ['label' => 'Dead letters', 'route' => 'dead-letters.index', 'match' => 'dead-letters.*', 'icon' => 'inbox'],
                ['label' => 'Monitoring', 'route' => 'monitoring.index', 'match' => 'monitoring.*', 'icon' => 'alert'],
                ['label' => 'Alerts', 'route' => 'alerts.index', 'match' => 'alerts.*', 'icon' => 'shield'],
                ['label' => 'Queues', 'route' => 'queue.index', 'match' => 'queue.*', 'icon' => 'clock'],
            ];

            $configNav = [
                ['label' => 'Sources', 'route' => 'sources.index', 'match' => 'sources.*', 'icon' => 'inbox'],
                ['label' => 'Endpoints', 'route' => 'endpoints.index', 'match' => 'endpoints.*', 'icon' => 'broadcast'],
                ['label' => 'Simulator', 'route' => 'simulator.index', 'match' => 'simulator.*', 'icon' => 'bolt'],
                ['label' => 'Organization', 'route' => 'organization.show', 'match' => 'organization.*', 'icon' => 'shield'],
                ['label' => 'Docs', 'route' => 'docs', 'match' => 'docs', 'icon' => 'book'],
            ];

            $section = match (true) {
                request()->routeIs('dashboard') => 'Dashboard',
                request()->routeIs('health.*') => 'Webhook health',
                request()->routeIs('events.*') => 'Events',
                request()->routeIs('deliveries.*') => 'Deliveries',
                request()->routeIs('dead-letters.*') => 'Dead letter queue',
                request()->routeIs('monitoring.*') => 'Monitoring',
                request()->routeIs('alerts.*') => 'Alert management',
                request()->routeIs('queue.*') => 'Queues & workers',
                request()->routeIs('sources.*') => 'Sources',
                request()->routeIs('endpoints.*') => 'Endpoints',
                request()->routeIs('simulator.*') => 'Webhook simulator',
                request()->routeIs('organization.*') => 'Organization',
                request()->routeIs('docs') => 'Docs',
                default => 'Overview',
            };
        @endphp

        <div class="flex min-h-screen">
            <aside class="sticky top-0 hidden h-screen w-72 shrink-0 flex-col border-r border-white/5 bg-slate-950/70 px-5 py-6 backdrop-blur lg:flex">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3 px-1">
                    <span class="relative grid size-10 place-items-center rounded-xl bg-gradient-to-br from-indigo-500 to-indigo-700 text-white shadow-lg shadow-indigo-900/40">
                        <svg viewBox="0 0 24 24" fill="none" class="size-5" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h10v10H7z" opacity=".35" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v4m0 10v4M3 12h4m10 0h4" />
                        </svg>
                    </span>
                    <span>
                        <span class="block text-base font-semibold tracking-tight text-white">HookRelay</span>
                        <span class="block text-[11px] font-medium uppercase tracking-[0.18em] text-slate-500">Webhook reliability</span>
                    </span>
                </a>

                <nav class="mt-9 flex flex-1 flex-col gap-7 overflow-y-auto pb-4">
                    <div>
                        <p class="px-3 text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-600">Monitor</p>
                        <div class="mt-2 space-y-1">
                            @foreach ($primaryNav as $item)
                                @php($active = request()->routeIs($item['match']))
                                <a href="{{ route($item['route']) }}"
                                   class="group flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition {{ $active ? 'bg-indigo-500/15 text-white ring-1 ring-inset ring-indigo-400/20' : 'text-slate-400 hover:bg-white/5 hover:text-slate-100' }}">
                                    <x-ui.icon :name="$item['icon']" class="size-[18px] {{ $active ? 'text-indigo-300' : 'text-slate-500 group-hover:text-slate-300' }}" />
                                    {{ $item['label'] }}
                                    @if ($item['label'] === 'Deliveries')
                                        <span class="ml-auto size-1.5 rounded-full bg-emerald-400/80"></span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <p class="px-3 text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-600">Configure</p>
                        <div class="mt-2 space-y-1">
                            @foreach ($configNav as $item)
                                @php($active = request()->routeIs($item['match']))
                                <a href="{{ route($item['route']) }}"
                                   class="group flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition {{ $active ? 'bg-indigo-500/15 text-white ring-1 ring-inset ring-indigo-400/20' : 'text-slate-400 hover:bg-white/5 hover:text-slate-100' }}">
                                    <x-ui.icon :name="$item['icon']" class="size-[18px] {{ $active ? 'text-indigo-300' : 'text-slate-500 group-hover:text-slate-300' }}" />
                                    {{ $item['label'] }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                </nav>

                <div class="space-y-3">
                    <div class="rounded-2xl border border-white/5 bg-slate-900/60 p-4">
                        <p class="flex items-center gap-2 text-xs font-semibold text-slate-300">
                            <span class="size-2 rounded-full bg-emerald-400 shadow-[0_0_10px_rgba(52,211,153,0.8)]"></span>
                            Queue driver: {{ config('queue.default') }}
                        </p>
                        <p class="mt-1.5 text-[11px] leading-5 text-slate-500">
                            Run <code class="rounded bg-white/5 px-1 py-0.5 font-mono text-[10px] text-slate-300">php artisan queue:work</code> to execute retries.
                        </p>
                    </div>

                    <div class="flex items-center gap-3 rounded-2xl border border-white/5 bg-white/[0.02] px-3 py-2.5">
                        <span class="grid size-8 place-items-center rounded-full bg-indigo-500/15 text-xs font-semibold text-indigo-300">
                            {{ str(auth()->user()->name)->substr(0, 2)->upper() }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-xs font-medium text-slate-200">{{ auth()->user()->name }}</span>
                            <span class="block truncate text-[11px] text-slate-500">{{ auth()->user()->email }}</span>
                        </span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="grid size-8 place-items-center rounded-lg text-slate-500 transition hover:bg-white/5 hover:text-rose-300" title="Sign out">
                                <x-ui.icon name="logout" class="size-4" />
                            </button>
                        </form>
                    </div>
                </div>
            </aside>

            <div class="flex min-w-0 flex-1 flex-col">
                <header class="sticky top-0 z-20 border-b border-white/5 bg-slate-950/80 backdrop-blur-xl">
                    <div class="flex h-16 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                        <div class="flex min-w-0 items-center gap-3">
                            <a href="{{ route('dashboard') }}" class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-indigo-500 to-indigo-700 text-white lg:hidden">
                                <svg viewBox="0 0 24 24" fill="none" class="size-5" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v4m0 10v4M3 12h4m10 0h4" />
                                </svg>
                            </a>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-white">{{ $section }}</p>
                                <p class="hidden text-[11px] text-slate-500 sm:block">Webhook operations workspace</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            @if (isset($tenantOrganization, $tenantProject))
                                <form method="POST" action="{{ route('tenant.switch') }}" class="hidden items-center gap-2 md:flex">
                                    @csrf
                                    <label for="tenant-switcher" class="sr-only">Switch organization and project</label>
                                    <select id="tenant-switcher" name="tenant" onchange="this.form.submit()"
                                            class="max-w-56 rounded-lg border border-white/10 bg-slate-900/70 px-2.5 py-1.5 text-xs text-slate-200 focus:border-indigo-400 focus:outline-none">
                                        @foreach (($tenantSwitcherPairs ?? collect()) as $pair)
                                            <option value="{{ $pair['value'] }}" @selected($pair['value'] === $tenantOrganization->id.':'.$tenantProject->id)>{{ $pair['label'] }}</option>
                                        @endforeach
                                    </select>
                                    <noscript><button type="submit" class="rounded-lg border border-white/10 px-2 py-1 text-xs text-slate-300">Switch</button></noscript>
                                </form>
                                <span class="hidden rounded-full px-2.5 py-1 text-[11px] font-medium ring-1 ring-inset lg:inline-flex {{ $tenantRole?->badgeClasses() }}">
                                    {{ $tenantRole?->label() ?? 'No role' }}
                                </span>
                            @endif
                            <span class="hidden items-center gap-1.5 rounded-full border border-emerald-400/20 bg-emerald-400/10 px-2.5 py-1 text-[11px] font-medium text-emerald-300 sm:inline-flex">
                                <span class="size-1.5 rounded-full bg-emerald-400"></span>
                                {{ app()->environment() }}
                            </span>
                            <a href="{{ route('docs') }}" class="hidden rounded-lg border border-white/10 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:border-white/20 hover:text-white sm:block">
                                Integration guide
                            </a>
                            <span class="inline-flex items-center gap-2 rounded-full border border-white/5 bg-white/[0.03] py-1 pl-1 pr-3 lg:hidden">
                                <span class="grid size-6 place-items-center rounded-full bg-indigo-500/15 text-[10px] font-semibold text-indigo-300">
                                    {{ str(auth()->user()->name)->substr(0, 2)->upper() }}
                                </span>
                                <span class="max-w-24 truncate text-[11px] text-slate-300">{{ auth()->user()->name }}</span>
                            </span>
                        </div>
                    </div>

                    <div class="flex gap-1 overflow-x-auto px-3 pb-3 lg:hidden">
                        @foreach (array_merge($primaryNav, $configNav) as $item)
                            @php($active = request()->routeIs($item['match']))
                            <a href="{{ route($item['route']) }}"
                               class="flex shrink-0 items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium transition {{ $active ? 'bg-indigo-500/15 text-indigo-200' : 'text-slate-400 hover:bg-white/5 hover:text-slate-200' }}">
                                <x-ui.icon :name="$item['icon']" class="size-4" />
                                {{ $item['label'] }}
                            </a>
                        @endforeach
                    </div>
                </header>

                <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-8 sm:px-6 lg:px-8">
                    @if (session('status'))
                        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200">
                            <span class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-emerald-400/20">
                                <x-ui.icon name="check" class="size-3.5" />
                            </span>
                            <p>{{ session('status') }}</p>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="mb-6 rounded-2xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
                            <p class="font-medium">Please fix the following:</p>
                            <ul class="mt-1.5 list-inside list-disc space-y-0.5 text-rose-200/90">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{ $slot }}
                </main>

                <footer class="border-t border-white/5 px-4 py-6 sm:px-6 lg:px-8">
                    <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 text-[11px] text-slate-600 sm:flex-row">
                        <p>HookRelay starter kit · Laravel {{ app()->version() }} + MySQL</p>
                        <p>Signature verification · Idempotency · Retries · DLQ · Ordering · Inspector · Simulator</p>
                    </div>
                </footer>
            </div>
        </div>
    </body>
</html>
