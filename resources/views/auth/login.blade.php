<x-layouts.guest title="Sign in">
    <div class="mx-auto flex min-h-screen w-full max-w-5xl items-center px-4 py-10 sm:px-6">
        <div class="grid w-full overflow-hidden rounded-3xl border border-white/10 bg-slate-900/50 shadow-2xl shadow-black/40 backdrop-blur-xl lg:grid-cols-[1.05fr_1fr]">
            <div class="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-enterprise via-signal to-midnight p-10 lg:flex">
                <div class="pointer-events-none absolute -right-24 -top-24 size-72 rounded-full bg-white/10 blur-3xl"></div>
                <div class="pointer-events-none absolute -bottom-24 -left-16 size-64 rounded-full bg-success/20 blur-3xl"></div>

                <div class="relative">
                    <div class="flex items-center gap-3">
                        <span class="grid size-11 place-items-center rounded-2xl bg-white/15 text-white ring-1 ring-white/20 backdrop-blur">
                            <svg viewBox="0 0 24 24" fill="none" class="size-6" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h10v10H7z" opacity=".35" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v4m0 10v4M3 12h4m10 0h4" />
                            </svg>
                        </span>
                        <div>
                            <p class="text-lg font-semibold tracking-tight text-white">ReliaHook</p>
                            <p class="text-[11px] uppercase tracking-[0.2em] text-cloud/70">Webhook reliability kit</p>
                        </div>
                    </div>

                    <h1 class="mt-12 max-w-md text-3xl font-semibold leading-tight tracking-tight text-white">
                        Reliable webhooks. Built for production.
                    </h1>
                    <p class="mt-4 max-w-sm text-sm leading-6 text-cloud/80">
                        A production-minded starter kit with signature verification, idempotency, automatic retries, full event logs, and one-click replay.
                    </p>

                    <div class="mt-6 flex flex-wrap items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.18em] text-white/90">
                        @foreach (['Secure', 'Deliver', 'Recover'] as $step)
                            <span class="rounded-full border border-white/20 bg-white/10 px-3 py-1 backdrop-blur">{{ $step }}</span>
                        @endforeach
                    </div>
                </div>

                <div class="relative mt-10 space-y-3">
                    @foreach ([
                        ['shield', 'HMAC signature verification with replay-attack protection'],
                        ['bolt', 'Idempotency keys block duplicate event processing'],
                        ['refresh', 'Exponential retries with an auditable attempt timeline'],
                    ] as [$icon, $text])
                        <div class="flex items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-3.5 py-3 backdrop-blur">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-white/10 text-white">
                                <x-ui.icon :name="$icon" class="size-4" />
                            </span>
                            <p class="text-xs leading-5 text-cloud/90">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="p-7 sm:p-10">
                <div class="lg:hidden">
                    <div class="flex items-center gap-3">
                        <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-enterprise to-signal text-white">
                            <svg viewBox="0 0 24 24" fill="none" class="size-5" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v4m0 10v4M3 12h4m10 0h4" />
                            </svg>
                        </span>
                        <span class="text-base font-semibold text-white">ReliaHook</span>
                    </div>
                </div>

                <div class="mt-8 lg:mt-0">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-signal">Operator console</p>
                    <h2 class="mt-2 text-2xl font-semibold tracking-tight text-white">Welcome back</h2>
                    <p class="mt-1 text-sm text-slate-400">Sign in to monitor webhook traffic and replay failed deliveries.</p>
                </div>

                @if ($errors->any())
                    <div class="mt-6 rounded-xl border border-rose-400/20 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" class="mt-7 space-y-5">
                    @csrf

                    <div>
                        <label for="email" class="block text-xs font-medium text-slate-300">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email', 'demo@reliahook.test') }}" required autofocus autocomplete="email"
                               class="mt-1.5 block w-full rounded-xl border border-white/10 bg-midnight/60 px-3.5 py-2.5 text-sm text-white shadow-inner shadow-black/20 placeholder:text-slate-600 focus:border-enterprise focus:outline-none focus:ring-2 focus:ring-enterprise/30 @error('email') border-rose-400/60 @enderror">
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-medium text-slate-300">Password</label>
                        <input id="password" name="password" type="password" value="password" required autocomplete="current-password"
                               class="mt-1.5 block w-full rounded-xl border border-white/10 bg-midnight/60 px-3.5 py-2.5 text-sm text-white shadow-inner shadow-black/20 placeholder:text-slate-600 focus:border-enterprise focus:outline-none focus:ring-2 focus:ring-enterprise/30 @error('password') border-rose-400/60 @enderror">
                    </div>

                    <label class="flex items-center gap-2.5 text-xs text-slate-400">
                        <input type="checkbox" name="remember" value="1" class="size-4 rounded border-white/15 bg-midnight text-enterprise focus:ring-enterprise/30">
                        Keep me signed in
                    </label>

                    <button type="submit" class="group flex w-full items-center justify-center gap-2 rounded-xl bg-enterprise px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-enterprise/40 transition hover:bg-enterprise/90 focus:outline-none focus:ring-2 focus:ring-enterprise focus:ring-offset-2 focus:ring-offset-slate-900">
                        Sign in to console
                        <x-ui.icon name="arrow-right" class="size-4 transition group-hover:translate-x-0.5" />
                    </button>
                </form>

                <div class="mt-7 rounded-xl border border-white/5 bg-white/[0.03] p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-500">Demo credentials</p>
                    <dl class="mt-2 space-y-1.5 text-xs">
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-slate-500">Email</dt>
                            <dd class="font-mono text-slate-300">demo@reliahook.test</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-slate-500">Password</dt>
                            <dd class="font-mono text-slate-300">password</dd>
                        </div>
                    </dl>
                </div>
            </div>
        </div>
    </div>
</x-layouts.guest>
