@php
    $howItWorksSteps = [
        [
            'number' => 1,
            'title' => 'Inquiry / Contact',
            'description' => 'Reach out to us through our website, phone, or email.',
            'icon' => 'chat-bubble-oval-left',
        ],
        [
            'number' => 2,
            'title' => 'Consultation & Scheduling',
            'description' => 'We discuss your needs, set a schedule, and answer your questions.',
            'icon' => 'calendar-days',
        ],
        [
            'number' => 3,
            'title' => 'Site Inspection',
            'description' => 'We assess the site and confirm project details.',
            'icon' => 'magnifying-glass',
        ],
        [
            'number' => 4,
            'title' => 'Quotation & Approval',
            'description' => 'We prepare a detailed quotation and review it with you for approval.',
            'icon' => 'document-text',
        ],
        [
            'number' => 5,
            'title' => 'Project Implementation & Completion',
            'description' => 'We execute the work with quality oversight through final turnover.',
            'icon' => 'cog-6-tooth',
        ],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        @include('partials.head', ['title' => __('Our Services')])
    </head>
    <body class="min-h-screen bg-[#F7F7F7] text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        {{-- Sticky Navigation Bar --}}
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
                    <a href="{{ route('services.index') }}" class="border-b-2 border-[#FFE000] py-1 text-zinc-950 dark:text-white">{{ __('SERVICES') }}</a>
                    <a href="{{ route('home') }}#projects" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('PROJECTS') }}</a>
                    <a href="{{ route('home') }}#process" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('PROCESS') }}</a>
                    <a href="{{ route('home') }}#announcements" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('ANNOUNCEMENTS') }}</a>
                    <a href="{{ route('home') }}#testimonials" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('REVIEWS') }}</a>
                    <a href="{{ route('inquiry-form') }}" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('CONTACT') }}</a>
                </nav>

                <div class="flex items-center gap-2.5">
                    <div class="hidden items-center gap-2.5 lg:flex">
                        @auth
                            <a
                                href="{{ route('dashboard') }}"
                                class="rounded-lg border border-zinc-300 px-3.5 py-2 text-xs font-semibold text-zinc-800 transition hover:border-zinc-950 dark:border-zinc-700 dark:text-zinc-200 dark:hover:border-white"
                            >
                                {{ __('Dashboard') }}
                            </a>
                        @endauth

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

            {{-- Mobile Dropdown Nav --}}
            <div x-show="mobileOpen" x-cloak class="border-t border-zinc-200 bg-white px-4 py-4 lg:hidden dark:border-zinc-800 dark:bg-zinc-950">
                <div class="flex flex-col gap-2 text-sm font-medium">
                    <a href="{{ route('home') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Home') }}</a>
                    <a href="{{ route('services.index') }}" @click="mobileOpen = false" class="rounded-lg bg-[#FFE000]/20 px-3 py-2 font-semibold text-zinc-950 dark:text-[#FFE000]">{{ __('Services') }}</a>
                    <a href="{{ route('home') }}#projects" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Projects') }}</a>
                    <a href="{{ route('home') }}#process" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Process') }}</a>
                    <a href="{{ route('home') }}#announcements" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Announcements') }}</a>
                    <a href="{{ route('inquiry-form') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Contact') }}</a>
                </div>
                <div class="mt-4 flex items-center gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                    @auth
                        <a href="{{ route('dashboard') }}" class="flex-1 rounded-lg border border-zinc-300 px-3 py-2 text-center text-xs font-semibold dark:border-zinc-700">{{ __('Dashboard') }}</a>
                    @endauth
                    <a href="{{ route('inquiry-form') }}" class="flex-1 rounded-lg bg-[#FFE000] px-3 py-2 text-center text-xs font-bold text-zinc-950">{{ __('Inquire Now') }}</a>
                </div>
            </div>
        </header>

        <main>
            {{-- Hero Banner --}}
            <section class="relative overflow-hidden border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                <img
                    src="{{ asset('images/hero-construction.jpg') }}"
                    alt="JG-Nora Builders Construction Services"
                    class="pointer-events-none absolute inset-y-0 right-0 h-full w-full object-cover object-right opacity-90 sm:w-3/5"
                />
                <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-white via-white/95 to-white/15 dark:from-zinc-950 dark:via-zinc-950/92 dark:to-zinc-950/20"></div>

                {{-- Diagonal Brand Yellow Edge Accent --}}
                <div class="pointer-events-none absolute -right-10 bottom-0 h-40 w-24 rotate-12 bg-[#FFE000]/90"></div>

                <div class="relative mx-auto flex min-h-[220px] max-w-7xl flex-col justify-center px-4 py-12 sm:px-6 lg:px-8">
                    <span class="mb-3 h-1 w-10 rounded-full bg-[#FFE000]"></span>
                    <h1 class="text-4xl font-extrabold tracking-tight text-zinc-950 sm:text-5xl dark:text-white">
                        {{ __('Our') }} <span class="text-[#F0C000] dark:text-[#FFE000]">{{ __('Services') }}</span>
                    </h1>
                    <p class="mt-3 max-w-md text-sm leading-relaxed text-zinc-600 sm:text-base dark:text-zinc-300">
                        {{ __('Practical construction solutions from planning and inspection to project completion.') }}
                    </p>
                </div>
            </section>

            {{-- Services We Offer (Dynamic from `services` Table) --}}
            <section class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
                <div class="text-center">
                    <div class="inline-flex items-center gap-3 text-lg font-extrabold tracking-tight text-zinc-950 sm:text-xl dark:text-white">
                        <span class="h-0.5 w-8 bg-[#FFE000]"></span>
                        <h2>{{ __('Services We Offer') }}</h2>
                        <span class="h-0.5 w-8 bg-[#FFE000]"></span>
                    </div>
                </div>

                @if ($services->isEmpty())
                    <div class="mt-10 rounded-2xl border border-dashed border-zinc-300 bg-white p-12 text-center dark:border-zinc-700 dark:bg-zinc-900">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">
                            {{ __('No active services are currently listed. Please check back soon or submit an inquiry.') }}
                        </p>
                    </div>
                @else
                    <div class="mt-10 grid grid-cols-1 gap-6 lg:grid-cols-2 lg:auto-rows-fr">
                        @foreach ($services as $service)
                            <article class="group flex h-full flex-col overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-xs transition hover:border-[#FFE000] hover:shadow-md sm:h-80 sm:flex-row dark:border-zinc-800 dark:bg-zinc-900">
                                <div class="relative h-56 w-full shrink-0 overflow-hidden bg-zinc-100 sm:h-full sm:w-56 dark:bg-zinc-800">
                                    <img
                                        src="{{ asset($service->image_path ?: 'images/hero-construction.jpg') }}"
                                        alt="{{ $service->service_name }}"
                                        class="h-full w-full object-cover object-center transition duration-300 group-hover:scale-105"
                                    />
                                </div>

                                <div class="flex flex-1 flex-col justify-start overflow-hidden p-6">
                                    <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950 shadow-xs">
                                        <flux:icon :name="$service->iconName()" class="size-6" />
                                    </div>

                                    <h3 class="mt-4 text-lg font-bold leading-snug text-zinc-950 dark:text-white">
                                        {{ $service->service_name }}
                                    </h3>

                                    <p class="mt-2 line-clamp-8 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">
                                        {{ $service->long_description ?: $service->short_description }}
                                    </p>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- How It Works (5-Step Section) --}}
            <section class="border-t border-zinc-200/80 bg-white py-14 dark:border-zinc-800 dark:bg-zinc-900/40">
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="text-center">
                        <div class="inline-flex items-center gap-3 text-lg font-extrabold tracking-tight text-zinc-950 sm:text-xl dark:text-white">
                            <span class="h-0.5 w-8 bg-[#FFE000]"></span>
                            <h2>{{ __('How It Works') }}</h2>
                            <span class="h-0.5 w-8 bg-[#FFE000]"></span>
                        </div>
                    </div>

                    <div class="mt-10 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        @foreach ($howItWorksSteps as $step)
                            <div class="flex flex-col items-center rounded-2xl border border-zinc-200/90 bg-white p-6 text-center shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                                <span class="flex size-8 items-center justify-center rounded-full bg-[#FFE000] text-xs font-extrabold text-zinc-950">
                                    {{ $step['number'] }}
                                </span>

                                <div class="mt-4 text-zinc-900 dark:text-zinc-100">
                                    <flux:icon :name="$step['icon']" class="size-8" />
                                </div>

                                <h3 class="mt-3 text-sm font-bold text-zinc-950 dark:text-white">
                                    {{ $step['title'] }}
                                </h3>

                                <p class="mt-1.5 text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">
                                    {{ $step['description'] }}
                                </p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            {{-- Have a Project in Mind CTA Banner --}}
            <section class="relative overflow-hidden bg-zinc-950">
                <img
                    src="{{ asset('images/hero-construction.jpg') }}"
                    alt=""
                    class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-30 grayscale"
                />
                <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/85 via-black/75 to-black/85"></div>
                <div class="pointer-events-none absolute -left-8 top-0 h-full w-14 -skew-x-12 bg-[#FFE000]"></div>
                <div class="pointer-events-none absolute -right-8 top-0 h-full w-14 -skew-x-12 bg-[#FFE000]"></div>

                <div class="relative mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-8 py-10 text-center sm:flex-row sm:text-left">
                    <div>
                        <h2 class="text-2xl font-extrabold tracking-tight text-white sm:text-3xl">
                            {{ __('Have a') }} <span class="text-[#FFE000]">{{ __('Project in Mind?') }}</span>
                        </h2>
                        <p class="mt-1 text-sm text-zinc-300">
                            {{ __('Contact JG-Nora Builders to discuss your requirements and arrange the next steps.') }}
                        </p>
                    </div>

                    <a
                        href="{{ route('inquiry-form') }}"
                        class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-[#FFE000] px-6 py-3 text-sm font-bold text-zinc-950 shadow-md transition hover:bg-[#F2D200]"
                    >
                        <span>{{ __('Inquire Now') }}</span>
                        <flux:icon.arrow-right class="size-4" />
                    </a>
                </div>
            </section>
        </main>

        {{-- Brand Footer --}}
        <footer class="border-t border-zinc-200 bg-white text-zinc-600 dark:border-zinc-800 dark:bg-[#1A1A1A] dark:text-zinc-300">
            <div class="mx-auto grid max-w-7xl grid-cols-1 gap-8 px-4 py-12 sm:px-6 md:grid-cols-3 lg:px-8">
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
                        <li><a href="{{ route('home') }}#projects" class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Projects') }}</a></li>
                        <li><a href="{{ route('home') }}#process" class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('How It Works') }}</a></li>
                        <li><a href="{{ route('home') }}#announcements" class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Announcements') }}</a></li>
                        <li><a href="{{ route('inquiry-form') }}" class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Inquire Now') }}</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Contact Us') }}</h3>
                    <ul class="mt-3 space-y-2.5 text-xs text-zinc-600 dark:text-zinc-400">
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
                        @if (Route::has('login'))
                            <span class="text-zinc-300 dark:text-zinc-600">|</span>
                            @auth
                                <a href="{{ route('dashboard') }}" class="text-zinc-500 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">
                                    {{ __('Dashboard') }}
                                </a>
                            @else
                                <a href="{{ route('login') }}" class="text-zinc-500 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">
                                    {{ __('Staff Login') }}
                                </a>
                            @endauth
                        @endif
                    </div>
                </div>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
