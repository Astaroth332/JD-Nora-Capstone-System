@props([
    'title' => null,
    'cardClass' => 'max-w-lg',
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[#FFD800] antialiased">
        <div class="relative flex min-h-svh w-full items-center justify-center overflow-hidden px-4 py-8 sm:px-8">
            {{-- Construction Background Photo --}}
            <img
                src="{{ asset('images/hero-construction.jpg') }}"
                alt=""
                class="pointer-events-none absolute inset-0 h-full w-full object-cover object-right"
            />

            {{-- Golden Brand Gradient Overlay --}}
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#FFD800] via-[#FFE000]/75 to-[#FFD800]/20"></div>
            <div class="pointer-events-none absolute inset-0 bg-[#FFD800]/25 mix-blend-color"></div>

            {{-- Auth Card --}}
            <div class="relative z-10 w-full {{ $cardClass }} rounded-2xl bg-white p-8 shadow-2xl ring-1 ring-black/5 sm:p-10 dark:bg-zinc-900 dark:ring-white/10">
                {{ $slot }}
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
