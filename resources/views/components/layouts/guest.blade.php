@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' · ReliaHook' : 'ReliaHook · Reliable webhooks. Built for production.' }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-full bg-midnight font-sans text-slate-200 antialiased">
        <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
            <div class="absolute left-1/2 top-0 size-[36rem] -translate-x-1/2 rounded-full bg-enterprise/20 blur-[130px]"></div>
            <div class="absolute -bottom-40 right-0 size-[28rem] rounded-full bg-success/10 blur-[120px]"></div>
            <div class="absolute inset-0 bg-[linear-gradient(to_right,rgba(148,163,184,0.05)_1px,transparent_1px),linear-gradient(to_bottom,rgba(148,163,184,0.05)_1px,transparent_1px)] bg-[size:64px_64px] [mask-image:radial-gradient(ellipse_at_center,black,transparent_75%)]"></div>
        </div>

        {{ $slot }}
    </body>
</html>
