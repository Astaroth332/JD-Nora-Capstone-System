<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        @include('partials.head', ['title' => $title ?? config('app.name')])
    </head>
    <body class="flex min-h-screen flex-col bg-[#F7F7F7] text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        {{-- Sticky Client Navigation Bar --}}
        <header x-data="{ mobileOpen: false }" class="sticky top-0 z-30 border-b border-zinc-200 bg-white/95 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/95">
            <x-client-topbar />
            <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <a href="{{ route('home') }}" class="flex shrink-0 items-center">
                    <img
                        src="{{ asset('images/logo.png') }}"
                        alt="JG Nora Builders"
                        class="h-10 w-auto object-contain dark:invert"
                    />
                </a>

                <nav class="hidden items-center gap-6 text-xs font-semibold tracking-wider text-zinc-700 lg:flex dark:text-zinc-300">
                    <a href="{{ route('home') }}" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('HOME') }}</a>
                    <a href="{{ route('services.index') }}" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('SERVICES') }}</a>
                    <a href="{{ route('home') }}#projects" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('PROJECTS') }}</a>
                    <a href="{{ route('home') }}#process" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('PROCESS') }}</a>
                    <a href="{{ route('home') }}#announcements" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('ANNOUNCEMENTS') }}</a>
                    <a href="{{ route('inquiry-form') }}" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('CONTACT') }}</a>
                </nav>

                <div class="flex items-center gap-2.5">
                    <div class="hidden items-center gap-2.5 lg:flex">
                        <a
                            href="{{ route('inquiry-form') }}"
                            class="rounded-lg bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
                        >
                            {{ __('Inquire Now') }}
                        </a>
                    </div>

                    {{-- Day / Night Switch --}}
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="$flux.dark.toString()"
                        @click="$flux.dark = ! $flux.dark"
                        aria-label="{{ __('Toggle dark mode') }}"
                        title="{{ __('Toggle day / night mode') }}"
                        class="relative inline-flex h-8 w-14 shrink-0 cursor-pointer items-center rounded-full border border-zinc-200 bg-zinc-100 p-1 transition-colors hover:border-[#FFE000] dark:border-zinc-700 dark:bg-zinc-800"
                    >
                        <span class="flex w-full items-center justify-between px-1">
                            <flux:icon.sun class="size-3.5 text-amber-500" />
                            <flux:icon.moon class="size-3.5 text-zinc-400 dark:text-[#FFE000]" />
                        </span>
                        <span
                            :class="$flux.dark ? 'translate-x-6 bg-zinc-950 text-[#FFE000]' : 'translate-x-0 bg-[#FFE000] text-zinc-950'"
                            class="pointer-events-none absolute left-1 flex size-6 items-center justify-center rounded-full shadow-xs transition-transform duration-200"
                        >
                            <flux:icon.sun x-show="! $flux.dark" class="size-3.5" />
                            <flux:icon.moon x-show="$flux.dark" x-cloak class="size-3.5" />
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="mobileOpen = !mobileOpen"
                        class="inline-flex items-center justify-center rounded-lg p-2 text-zinc-700 hover:bg-zinc-100 lg:hidden dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Toggle navigation') }}"
                    >
                        <flux:icon.bars-3 x-show="!mobileOpen" class="size-6" />
                        <flux:icon.x-mark x-show="mobileOpen" x-cloak class="size-6" />
                    </button>
                </div>
            </div>

            <div x-show="mobileOpen" x-cloak class="border-t border-zinc-200 bg-white px-4 py-4 lg:hidden dark:border-zinc-800 dark:bg-zinc-950">
                <div class="flex flex-col gap-2 text-sm font-medium">
                    <a href="{{ route('home') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Home') }}</a>
                    <a href="{{ route('services.index') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Services') }}</a>
                    <a href="{{ route('inquiry-form') }}" @click="mobileOpen = false" class="rounded-lg bg-[#FFE000]/20 px-3 py-2 font-semibold text-zinc-950 dark:text-[#FFE000]">{{ __('Inquire Now') }}</a>
                </div>
            </div>
        </header>

        <main class="flex-1">
            {{ $slot }}
        </main>

        {{-- Brand Footer --}}
        <footer class="mt-auto border-t border-zinc-200 bg-white text-zinc-600 dark:border-zinc-800 dark:bg-[#1A1A1A] dark:text-zinc-300">
            <div class="mx-auto grid max-w-7xl grid-cols-1 gap-8 px-4 py-10 sm:px-6 md:grid-cols-3 lg:px-8">
                <div>
                    <img
                        src="{{ asset('images/logo.png') }}"
                        alt="JG Nora Builders"
                        class="h-12 w-auto object-contain dark:mix-blend-lighten dark:[filter:invert(1)_brightness(0.88)_sepia(1)_saturate(12)_hue-rotate(8deg)_brightness(1.12)]"
                    />
                    <p class="mt-3 max-w-xs text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                        {{ __('Quality Construction. Reliable Service. Lasting Value. Serving Morong, Rizal, and surrounding areas in Calabarzon.') }}
                    </p>
                </div>

                <div>
                    <h3 class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Quick Links') }}</h3>
                    <ul class="mt-3 space-y-2 text-xs text-zinc-600 dark:text-zinc-400">
                        <li><a href="{{ route('home') }}" class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Home') }}</a></li>
                        <li><a href="{{ route('services.index') }}" class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Services') }}</a></li>
                        <li><a href="{{ route('inquiry-form') }}" class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Inquire Now') }}</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Contact Us') }}</h3>
                    <ul class="mt-3 space-y-2 text-xs text-zinc-600 dark:text-zinc-400">
                        <li class="flex items-start gap-2">
                            <flux:icon.map-pin class="mt-0.5 size-4 shrink-0 text-[#D4A800] dark:text-[#FFE000]" />
                            <span>65 National Road, Morong, 1860 Rizal, Calabarzon, Philippines</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <flux:icon.phone class="size-4 shrink-0 text-[#D4A800] dark:text-[#FFE000]" />
                            <span>+63 912 345 6789</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <flux:icon.envelope class="size-4 shrink-0 text-[#D4A800] dark:text-[#FFE000]" />
                            <span>jgnorabuilders@gmail.com</span>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="border-t border-zinc-200 px-4 py-4 text-xs text-zinc-500 sm:px-6 lg:px-8 dark:border-zinc-800 dark:text-zinc-400">
                <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 sm:flex-row">
                    <p>&copy; {{ now()->year }} JG-Nora Builders. {{ __('All rights reserved.') }}</p>
                    <div class="flex items-center gap-4">
                        <span>{{ __('Privacy Policy') }}</span>
                        <span class="text-zinc-300 dark:text-zinc-600">|</span>
                        <span>{{ __('Terms of Service') }}</span>
                    </div>
                </div>
            </div>
        </footer>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
