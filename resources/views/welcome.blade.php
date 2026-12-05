@php
    $processSteps = [
        [
            'number' => 1,
            'title' => 'Inquiry & Contact',
            'description' => 'Submit your project details and preferred dates online.',
            'icon' => 'envelope',
        ],
        [
            'number' => 2,
            'title' => 'Scheduling',
            'description' => 'Confirm an appointment slot that fits your availability.',
            'icon' => 'calendar-days',
        ],
        [
            'number' => 3,
            'title' => 'Site Inspection',
            'description' => 'On-site technical evaluation and accurate measurements.',
            'icon' => 'magnifying-glass',
        ],
        [

            'number' => 4,
            'title' => 'Consultation',
            'description' => 'Discuss your goals and project scope with our team.',
            'icon' => 'chat-bubble-left-right',
        ],
        [
            'number' => 5,
            'title' => 'Quotation',
            'description' => 'Receive a clear, itemized proposal and project estimate.',
            'icon' => 'document-text',
        ],
        [
            'number' => 6,
            'title' => 'Client Approval',
            'description' => 'Review final deliverables, materials, and project timeline.',
            'icon' => 'check-badge',
        ],
        [
            'number' => 7,
            'title' => 'Project Execution',
            'description' => 'Dedicated engineers and field staff bring your build to life.',
            'icon' => 'cog-6-tooth',
        ],
        [
            'number' => 8,
            'title' => 'Completion',
            'description' => 'Final quality walkthrough and seamless project handover.',
            'icon' => 'flag',
        ],
        [
            'number' => 9,
            'title' => 'Maintenance & Ongoing Support',
            'description' => 'Reliable post-completion support whenever you need us.',
            'icon' => 'sparkles',
        ],
    ];

    $projects = [
        [
            'title' => 'Residential House',
            'location' => 'Morong, Rizal',
            'image' => 'images/home-hero-house.jpg',
        ],
        [
            'title' => 'Commercial Building',
            'location' => 'Baras, Rizal',
            'image' => 'images/hero-construction.jpg',
        ],
        [
            'title' => 'Road Construction',
            'location' => 'National Road, Morong',
            'image' => 'images/service-civil.jpg',
        ],
        [
            'title' => 'Renovation Project',
            'location' => 'Morong, Rizal',
            'image' => 'images/service-renovation.jpg',
        ],
        [
            'title' => 'Solar Installation',
            'location' => 'Tanay, Rizal',
            'image' => 'images/service-solar.jpg',
        ],
    ];

    $announcements = [
        [
            'date' => 'Jan 15, 2026',
            'title' => 'Solar Installation Services Update',
            'excerpt' => 'We now offer upgraded solar panel installation packages for both residential homes and commercial properties.',
            'image' => 'images/service-solar.jpg',
        ],
        [
            'date' => 'Jan 10, 2026',
            'title' => 'Newly Completed Project',
            'excerpt' => 'Successfully turned over a two-story modern residential build in Morong with full electrical and solar integration.',
            'image' => 'images/home-hero-house.jpg',
        ],
        [
            'date' => 'Jan 05, 2026',
            'title' => 'Online Inquiry & Scheduling',
            'excerpt' => 'Clients can now submit project inquiries online and receive automated appointment slot confirmations by email.',
            'image' => 'images/hero-construction.jpg',
        ],
    ];

    $testimonials = [
        [
            'quote' => 'JG NORA made it easier for us to build our dream home. Smooth communication from site inspection all the way to turnover.',
            'name' => 'Juan A.',
            'role' => 'Homeowner',
            'initials' => 'JA',
        ],
        [
            'quote' => 'Professional, responsive, and great quality work. The engineering team finished on schedule and exceeded expectations. Highly recommended!',
            'name' => 'Maria M.',
            'role' => 'Business Owner',
            'initials' => 'MM',
        ],
        [
            'quote' => 'I knew nothing about solar panels, but the JG Nora team explained what capacity our home needed and installed everything cleanly.',
            'name' => 'Carlo G.',
            'role' => 'Homeowner',
            'initials' => 'CG',
        ],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">

<head>
    @include('partials.head', ['title' => 'JG-Nora Builders'])
</head>

<body class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
    {{-- Sticky Client Navigation Bar --}}
    <header x-data="{ mobileOpen: false }"
        class="sticky top-0 z-30 border-b border-zinc-200 bg-white/95 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/95">
        <x-client-topbar />
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
            <a href="#home" class="flex shrink-0 items-center">
                <img src="{{ asset('images/logo.png') }}" alt="JG Nora Builders"
                    class="h-10 w-auto object-contain dark:invert" />
            </a>

            <nav
                class="hidden items-center gap-6 text-xs font-semibold tracking-wider text-zinc-700 lg:flex dark:text-zinc-300">
                <a href="#home"
                    class="border-b-2 border-[#FFE000] py-1 text-zinc-950 dark:text-white">{{ __('HOME') }}</a>
                <a href="{{ route('services.index') }}"
                    class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('SERVICES') }}</a>
                <a href="#projects"
                    class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('PROJECTS') }}</a>
                <a href="#announcements"
                    class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('ANNOUNCEMENTS') }}</a>
                <a href="#testimonials"
                    class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('FEEDBACKS') }}</a>
                <a href="{{ route('inquiry-form') }}"
                    class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('CONTACT') }}</a>
            </nav>

            <div class="flex items-center gap-2.5">
                <div class="hidden items-center gap-2.5 lg:flex">
                    @auth
                        <a href="{{ route('dashboard') }}"
                            class="rounded-lg border border-zinc-300 px-3.5 py-2 text-xs font-semibold text-zinc-800 transition hover:border-zinc-950 dark:border-zinc-700 dark:text-zinc-200 dark:hover:border-white">
                            {{ __('Dashboard') }}
                        </a>
                    @endauth

                    <a href="{{ route('inquiry-form') }}"
                        class="rounded-lg bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]">
                        {{ __('Inquire Now') }}
                    </a>
                </div>

                {{-- Day / Night Switch --}}
                <button type="button" role="switch" :aria-checked="$flux.dark.toString()"
                    @click="$flux.dark = ! $flux.dark" aria-label="{{ __('Toggle dark mode') }}"
                    title="{{ __('Toggle day / night mode') }}"
                    class="relative inline-flex h-8 w-14 shrink-0 cursor-pointer items-center rounded-full border border-zinc-200 bg-zinc-100 p-1 transition-colors hover:border-[#FFE000] dark:border-zinc-700 dark:bg-zinc-800">
                    <span class="flex w-full items-center justify-between px-1">
                        <flux:icon.sun class="size-3.5 text-amber-500" />
                        <flux:icon.moon class="size-3.5 text-zinc-400 dark:text-[#FFE000]" />
                    </span>
                    <span
                        :class="$flux.dark ? 'translate-x-6 bg-zinc-950 text-[#FFE000]' : 'translate-x-0 bg-[#FFE000] text-zinc-950'"
                        class="pointer-events-none absolute left-1 flex size-6 items-center justify-center rounded-full shadow-xs transition-transform duration-200">
                        <flux:icon.sun x-show="! $flux.dark" class="size-3.5" />
                        <flux:icon.moon x-show="$flux.dark" x-cloak class="size-3.5" />
                    </span>
                </button>

                {{-- Mobile Menu Toggle --}}
                <button type="button" @click="mobileOpen = !mobileOpen"
                    class="inline-flex items-center justify-center rounded-lg p-2 text-zinc-700 hover:bg-zinc-100 lg:hidden dark:text-zinc-300 dark:hover:bg-zinc-800"
                    aria-label="{{ __('Toggle navigation') }}">
                    <flux:icon.bars-3 x-show="!mobileOpen" class="size-6" />
                    <flux:icon.x-mark x-show="mobileOpen" x-cloak class="size-6" />
                </button>
            </div>
        </div>

        {{-- Mobile Dropdown Nav --}}
        <div x-show="mobileOpen" x-cloak
            class="border-t border-zinc-200 bg-white px-4 py-4 lg:hidden dark:border-zinc-800 dark:bg-zinc-950">
            <div class="flex flex-col gap-2 text-sm font-medium">
                <a href="#home" @click="mobileOpen = false"
                    class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Home') }}</a>
                <a href="{{ route('services.index') }}" @click="mobileOpen = false"
                    class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Services') }}</a>
                <a href="#projects" @click="mobileOpen = false"
                    class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Projects') }}</a>
                <a href="#announcements" @click="mobileOpen = false"
                    class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Announcements') }}</a>
                <a href="#testimonials" @click="mobileOpen = false"
                    class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Feedback') }}</a>
                <a href="{{ route('inquiry-form') }}" @click="mobileOpen = false"
                    class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Contact') }}</a>
            </div>
            <div class="mt-4 flex items-center gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                @auth
                    <a href="{{ route('dashboard') }}"
                        class="flex-1 rounded-lg border border-zinc-300 px-3 py-2 text-center text-xs font-semibold dark:border-zinc-700">{{ __('Dashboard') }}</a>
                @endauth
                <a href="{{ route('inquiry-form') }}"
                    class="flex-1 rounded-lg bg-[#FFE000] px-3 py-2 text-center text-xs font-bold text-zinc-950">{{ __('Inquire Now') }}</a>
            </div>
        </div>
    </header>

    <main>
        {{-- Hero Section --}}
        <section id="home" class="relative overflow-hidden bg-zinc-950 text-white">
            <img src="{{ asset('images/home-hero-house.jpg') }}" alt="JG-Nora Builders Residential Construction"
                class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center" />
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/92 via-black/72 to-black/25">
            </div>

            {{-- Brand Diagonal Yellow Corner Accents --}}
            <div
                class="pointer-events-none absolute left-0 top-0 h-32 w-32 -translate-x-16 -translate-y-16 rotate-45 bg-[#FFE000]">
            </div>
            <div
                class="pointer-events-none absolute bottom-0 right-0 h-28 w-28 translate-x-14 translate-y-14 rotate-45 bg-[#FFE000]">
            </div>

            <div
                class="relative mx-auto flex min-h-[470px] max-w-7xl flex-col justify-between px-4 py-16 sm:px-6 lg:flex-row lg:items-end lg:px-8 lg:py-20">
                <div class="max-w-xl">
                    <h1 class="text-3xl font-extrabold leading-tight tracking-tight text-white sm:text-4xl lg:text-5xl">
                        {{ __('Your Trusted Partner in') }}
                        <span class="block text-[#FFE000]">{{ __('Construction & Sustainable') }}</span>
                        {{ __('Solutions') }}
                    </h1>

                    <p class="mt-4 text-sm leading-relaxed text-zinc-200 sm:text-base">
                        {{ __('JG Nora Builders is a full-service construction and engineering firm dedicated to delivering high-quality, durable, and sustainable construction solutions for residential, commercial, and infrastructure projects in Morong, Rizal, and nearby areas across Calabarzon.') }}
                    </p>

                    <div class="mt-7 flex flex-wrap items-center gap-3">
                        <a href="{{ route('inquiry-form') }}"
                            class="inline-flex items-center gap-2 rounded-lg bg-[#FFE000] px-5 py-2.5 text-sm font-bold text-zinc-950 shadow-md transition hover:bg-[#F2D200]">
                            <flux:icon.envelope class="size-4" />
                            <span>{{ __('Inquire Now') }}</span>
                        </a>

                        <a href="#services"
                            class="inline-flex items-center gap-2 rounded-lg border border-white/60 bg-black/40 px-5 py-2.5 text-sm font-semibold text-white backdrop-blur-xs transition hover:border-[#FFE000] hover:text-[#FFE000]">
                            <span>{{ __('Our Services') }}</span>
                        </a>
                    </div>
                </div>

                <div class="mt-10 hidden text-right lg:block">
                    <p class="font-serif text-2xl font-bold italic tracking-wide text-white drop-shadow">
                        {{ __('Quality Builds.') }}
                    </p>
                    <p class="font-serif text-xl font-semibold italic text-[#FFE000] drop-shadow">
                        {{ __('Lasting Value.') }}
                    </p>
                </div>
            </div>
        </section>

        {{-- Our Services Section --}}
        <section id="services" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <div
                    class="inline-flex items-center gap-3 text-xs font-bold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                    <span class="h-0.5 w-8 bg-[#FFE000]"></span>
                    <span>{{ __('OUR SERVICES') }}</span>
                    <span class="h-0.5 w-8 bg-[#FFE000]"></span>
                </div>
                <h2 class="mt-2.5 text-2xl font-extrabold tracking-tight text-zinc-950 sm:text-3xl dark:text-white">
                    {{ __('Comprehensive Construction & Engineering Solutions') }}
                </h2>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    {{ __('From residential builds to large-scale infrastructure, we provide end-to-end engineering and construction services tailored to your needs.') }}
                </p>
            </div>

            <div class="mt-10 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($services as $service)
                    <div
                        class="group flex flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xs transition hover:-translate-y-0.5 hover:border-[#FFE000] hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                        <div class="relative h-36 overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                            <img src="{{ asset($service->image_path ?: 'images/hero-construction.jpg') }}"
                                alt="{{ $service->service_name }}"
                                class="h-full w-full object-cover object-center transition duration-300 group-hover:scale-105" />
                        </div>

                        <div class="relative flex flex-1 flex-col px-4 pb-4 pt-6">
                            <div
                                class="absolute -top-5 left-4 flex size-10 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950 ring-4 ring-white dark:ring-zinc-900">
                                <flux:icon :name="$service->iconName()" class="size-5" />
                            </div>

                            <h3 class="text-sm font-bold leading-snug text-zinc-950 dark:text-white">
                                {{ $service->service_name }}
                            </h3>
                            <p class="mt-1.5 flex-1 text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                                {{ $service->short_description }}
                            </p>

                            <div class="mt-4">
                                <a href="{{ route('inquiry-form') }}"
                                    class="inline-flex size-7 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950 transition hover:bg-[#F2D200]"
                                    aria-label="{{ __('Inquire about :service', ['service' => $service->service_name]) }}">
                                    <flux:icon.arrow-right class="size-3.5" />
                                </a>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Our Process / How It Works Section --}}
        <section id="process"
            class="border-y border-zinc-100 bg-[#FAFAFA] py-16 dark:border-zinc-900 dark:bg-zinc-900/40">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:items-start">
                    <div class="lg:col-span-3">
                        <div
                            class="inline-flex items-center gap-2.5 text-xs font-bold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                            <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                            <span>{{ __('OUR PROCESS') }}</span>
                            <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                        </div>

                        <h2
                            class="mt-2.5 text-2xl font-extrabold tracking-tight text-zinc-950 sm:text-3xl dark:text-white">
                            {{ __('How It Works') }}
                        </h2>

                        <p class="mt-2.5 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">
                            {{ __('From initial inquiry to project completion, we guide you through every step with clarity and accountability.') }}
                        </p>

                        <a href="{{ route('inquiry-form') }}"
                            class="mt-6 inline-flex items-center gap-2 rounded-lg bg-[#FFE000] px-4 py-2.5 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]">
                            <span>{{ __('Inquire Now') }}</span>
                            <flux:icon.arrow-right class="size-3.5" />
                        </a>
                    </div>

                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-5 lg:col-span-9">
                        @foreach ($processSteps as $step)
                            <div
                                class="flex flex-col rounded-xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-[#FFE000] text-zinc-950">
                                        <flux:icon :name="$step['icon']" class="size-4" />
                                    </span>
                                    <span class="text-xs font-extrabold text-zinc-950 dark:text-white">
                                        {{ $step['number'] }}
                                    </span>
                                </div>

                                <h3 class="mt-3 text-xs font-bold text-zinc-950 dark:text-white">
                                    {{ $step['title'] }}
                                </h3>
                                <p class="mt-1 text-[11px] leading-relaxed text-zinc-500 dark:text-zinc-400">
                                    {{ $step['description'] }}
                                </p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- Completed Projects Section --}}
        <section id="projects" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <div
                        class="inline-flex items-center gap-2.5 text-xs font-bold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                        <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                        <span>{{ __('OUR PROJECTS') }}</span>
                        <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                    </div>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-zinc-950 sm:text-3xl dark:text-white">
                        {{ __('Completed Projects') }}
                    </h2>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ __('Take a look at some of our recently completed projects.') }}
                    </p>
                </div>

                <a href="{{ route('inquiry-form') }}"
                    class="inline-flex self-start rounded-lg bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] sm:self-auto">
                    {{ __('Start Your Project') }}
                </a>
            </div>

            <div class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ($projects as $project)
                    <div
                        class="group overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xs transition hover:border-[#FFE000] hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                        <div class="h-36 overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                            <img src="{{ asset($project['image']) }}" alt="{{ $project['title'] }}"
                                class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />
                        </div>
                        <div class="p-3.5">
                            <h3 class="text-sm font-bold text-zinc-950 dark:text-white">
                                {{ $project['title'] }}
                            </h3>
                            <p class="mt-1 flex items-center gap-1 text-xs text-zinc-500 dark:text-zinc-400">
                                <flux:icon.map-pin class="size-3.5 shrink-0 text-[#C89F00]" />
                                <span class="truncate">{{ $project['location'] }}</span>
                            </p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- News & Announcements Section --}}
        <section id="announcements"
            class="border-y border-zinc-100 bg-[#FAFAFA] py-16 dark:border-zinc-900 dark:bg-zinc-900/40">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex items-start gap-3">
                    <div
                        class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                        <flux:icon.megaphone class="size-5" />
                    </div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-zinc-500 dark:text-zinc-400">
                            {{ __('NEWS & ANNOUNCEMENTS') }}
                        </p>
                        <h2 class="mt-0.5 text-2xl font-extrabold tracking-tight text-zinc-950 dark:text-white">
                            {{ __('Stay updated with our latest news') }}
                        </h2>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                            {{ __('Latest company milestones, service announcements, and scheduling updates from JG-Nora Builders.') }}
                        </p>
                    </div>
                </div>

                <div class="mt-8 grid grid-cols-1 gap-6 md:grid-cols-3">
                    @foreach ($announcements as $item)
                        <article
                            class="flex flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xs transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                            <div class="relative h-44 overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                                <img src="{{ asset($item['image']) }}" alt="{{ $item['title'] }}"
                                    class="h-full w-full object-cover" />
                                <span
                                    class="absolute left-3 top-3 rounded-md bg-[#FFE000] px-2.5 py-1 text-[11px] font-bold text-zinc-950 shadow-xs">
                                    {{ $item['date'] }}
                                </span>
                            </div>

                            <div class="flex flex-1 flex-col p-5">
                                <h3 class="text-base font-bold text-zinc-950 dark:text-white">
                                    {{ $item['title'] }}
                                </h3>
                                <p class="mt-2 flex-1 text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                                    {{ $item['excerpt'] }}
                                </p>

                                <div class="mt-4">
                                    <a href="{{ route('inquiry-form') }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#FFE000] px-3.5 py-1.5 text-xs font-bold text-zinc-950 transition hover:bg-[#F2D200]">
                                        <span>{{ __('Read More') }}</span>
                                        <flux:icon.arrow-right class="size-3.5" />
                                    </a>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Testimonials Section --}}
        <section id="testimonials" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <div
                    class="inline-flex items-center gap-3 text-xs font-bold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                    <span class="h-0.5 w-8 bg-[#FFE000]"></span>
                    <span>{{ __('WHAT OUR CLIENTS SAY') }}</span>
                    <span class="h-0.5 w-8 bg-[#FFE000]"></span>
                </div>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                    {{ __('Your trust is our foundation. Read what homeowners and business partners say about working with JG-Nora Builders.') }}
                </p>
            </div>

            <div class="mt-10 grid grid-cols-1 gap-6 md:grid-cols-3">
                @foreach ($testimonials as $review)
                    <div
                        class="flex flex-col justify-between rounded-2xl border border-zinc-200 bg-white p-6 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                        <div>
                            <div class="flex items-center gap-1 text-[#F5C400]">
                                @for (
                                        $star = 0;
                                        $star
                                        < 5;
                                        $star++
                                    )
                                    <flux:icon.star variant="solid" class="size-4" />
                                @endfor
                            </div>

                            <p class="mt-4 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
                                &ldquo;{{ $review['quote'] }}&rdquo;
                            </p>
                        </div>

                        <div class="mt-6 flex items-center gap-3 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                            <div
                                class="flex size-10 items-center justify-center rounded-full bg-[#FFE000] text-xs font-bold text-zinc-950">
                                {{ $review['initials'] }}
                            </div>
                            <div>
                                <p class="text-sm font-bold text-zinc-950 dark:text-white">{{ $review['name'] }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $review['role'] }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Our Location Section --}}
        <section id="location"
            class="border-t border-zinc-100 bg-[#FAFAFA] py-16 dark:border-zinc-900 dark:bg-zinc-900/40">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div>
                    <div
                        class="inline-flex items-center gap-2.5 text-xs font-bold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                        <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                        <span>{{ __('OUR LOCATION') }}</span>
                        <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ __('JG Nora Builders is located at 65 National Road, Morong, 1860 Rizal, Calabarzon, Philippines.') }}
                    </p>
                </div>

                <div
                    class="mt-6 overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                    <iframe title="JG-Nora Builders Location Map"
                        src="https://maps.google.com/maps?q=JG%20Nora%20Builders%2C%2065%20National%20Road%2C%201860%20Morong%2C%20Rizal&amp;z=16&amp;output=embed"
                        class="h-80 w-full border-0 sm:h-96" loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>
            </div>
        </section>

        {{-- Pre-Footer CTA Banner --}}
        <section class="relative overflow-hidden bg-zinc-950">
            <img src="{{ asset('images/hero-construction.jpg') }}" alt=""
                class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-50" />
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/75 via-black/60 to-black/75">
            </div>

            <div
                class="relative mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-12 text-center sm:flex-row sm:px-6 sm:text-left lg:px-8">
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight text-white sm:text-3xl">
                        {{ __("Let's Build Your Dream Together") }}
                    </h2>
                    <p class="mt-1 text-sm text-zinc-200">
                        {{ __('Ready to start your residential, commercial, or solar project? Request an appointment today.') }}
                    </p>
                </div>

                <a href="{{ route('inquiry-form') }}"
                    class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-[#FFE000] px-6 py-3 text-sm font-bold text-zinc-950 shadow-md transition hover:bg-[#F2D200]">
                    <span>{{ __('Inquire Now') }}</span>
                    <flux:icon.arrow-right class="size-4" />
                </a>
            </div>
        </section>
    </main>

    {{-- Brand Footer --}}
    <footer
        class="border-t border-zinc-200 bg-white text-zinc-600 dark:border-zinc-800 dark:bg-[#1A1A1A] dark:text-zinc-300">
        <div class="mx-auto grid max-w-7xl grid-cols-1 gap-8 px-4 py-12 sm:px-6 md:grid-cols-3 lg:px-8">
            <div>
                <img src="{{ asset('images/logo.png') }}" alt="JG Nora Builders"
                    class="h-12 w-auto object-contain dark:mix-blend-lighten dark:[filter:invert(1)_brightness(0.88)_sepia(1)_saturate(12)_hue-rotate(8deg)_brightness(1.12)]" />
                <p class="mt-3 max-w-xs text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                    {{ __('Quality Construction. Reliable Service. Lasting Value. Serving Morong, Rizal, and surrounding areas in Calabarzon.') }}
                </p>
            </div>

            <div>
                <h3 class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Quick Links') }}</h3>
                <ul class="mt-3 space-y-2 text-xs text-zinc-600 dark:text-zinc-400">
                    <li><a href="#home"
                            class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Home') }}</a></li>
                    <li><a href="{{ route('services.index') }}"
                            class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Services') }}</a>
                    </li>
                    <li><a href="#projects"
                            class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Projects') }}</a>
                    </li>
                    <li><a href="#announcements"
                            class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Announcements') }}</a>
                    </li>
                    <li><a href="{{ route('inquiry-form') }}"
                            class="transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('Inquire Now') }}</a>
                    </li>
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
                        <span>jdnorabuilder@gmail.com</span>
                    </li>
                </ul>
            </div>
        </div>

        <div
            class="border-t border-zinc-200 px-4 py-4 text-xs text-zinc-500 sm:px-6 lg:px-8 dark:border-zinc-800 dark:text-zinc-400">
            <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 sm:flex-row">
                <p>&copy; {{ now()->year }} JG-Nora Builders. {{ __('All rights reserved.') }}</p>
                <div class="flex items-center gap-4">
                    <span>{{ __('Privacy Policy') }}</span>
                    <span class="text-zinc-300 dark:text-zinc-600">|</span>
                    <span>{{ __('Terms of Service') }}</span>
                    @if (Route::has('login'))
                        <span class="text-zinc-300 dark:text-zinc-600">|</span>
                        @auth
                            <a href="{{ route('dashboard') }}"
                                class="text-zinc-500 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">
                                {{ __('Dashboard') }}
                            </a>
                        @else
                            <a href="{{ route('login') }}"
                                class="text-zinc-500 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">
                                {{ __('Login') }}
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