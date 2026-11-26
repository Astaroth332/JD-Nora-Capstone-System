<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        @include('partials.head', ['title' => __('Project Inquiry')])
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
                    <a href="{{ route('services.index') }}" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('SERVICES') }}</a>
                    <a href="{{ route('home') }}#projects" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('PROJECTS') }}</a>
                    <a href="{{ route('home') }}#process" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('PROCESS') }}</a>
                    <a href="{{ route('home') }}#announcements" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('ANNOUNCEMENTS') }}</a>
                    <a href="{{ route('home') }}#testimonials" class="py-1 transition hover:text-zinc-950 dark:hover:text-[#FFE000]">{{ __('REVIEWS') }}</a>
                    <a href="{{ route('inquiry-form') }}" class="border-b-2 border-[#FFE000] py-1 text-zinc-950 dark:text-white">{{ __('CONTACT') }}</a>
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
                    <a href="{{ route('services.index') }}" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Services') }}</a>
                    <a href="{{ route('home') }}#projects" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Projects') }}</a>
                    <a href="{{ route('home') }}#process" @click="mobileOpen = false" class="rounded-lg px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-900">{{ __('Process') }}</a>
                    <a href="{{ route('inquiry-form') }}" @click="mobileOpen = false" class="rounded-lg bg-[#FFE000]/20 px-3 py-2 font-semibold text-zinc-950 dark:text-[#FFE000]">{{ __('Contact') }}</a>
                </div>
                @auth
                    <div class="mt-4 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                        <a href="{{ route('dashboard') }}" class="block rounded-lg border border-zinc-300 px-3 py-2 text-center text-xs font-semibold dark:border-zinc-700">{{ __('Dashboard') }}</a>
                    </div>
                @endauth
            </div>
        </header>

        <main>
            {{-- Dark Construction Hero Banner --}}
            <section class="relative overflow-hidden bg-zinc-950 text-white">
                <img
                    src="{{ asset('images/hero-construction.jpg') }}"
                    alt=""
                    class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-55"
                />
                <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/92 via-black/78 to-black/40"></div>
                <div class="pointer-events-none absolute left-0 top-0 h-24 w-24 -translate-x-12 -translate-y-12 rotate-45 bg-[#FFE000]"></div>
                <div class="pointer-events-none absolute bottom-0 right-0 h-24 w-24 translate-x-12 translate-y-12 rotate-45 bg-[#FFE000]"></div>

                <div class="relative mx-auto flex min-h-[210px] max-w-7xl flex-col justify-between gap-4 px-4 py-12 sm:flex-row sm:items-end sm:px-6 lg:px-8">
                    <div class="max-w-xl">
                        <p class="text-xs font-bold uppercase tracking-widest text-[#FFE000]">
                            {{ __('Get in Touch') }}
                        </p>
                        <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-white sm:text-4xl">
                            {{ __('Project') }} <span class="text-[#FFE000]">{{ __('Inquiry') }}</span>
                        </h1>
                        <p class="mt-2.5 text-sm leading-relaxed text-zinc-300">
                            {{ __("Have a project in mind or need a site inspection? Submit your details and preferred dates below and we'll schedule an appointment with our team.") }}
                        </p>
                    </div>

                    <p class="hidden font-serif text-xl font-bold italic text-white/95 sm:block">
                        {{ __('Build Your Dreams') }} <span class="text-[#FFE000]">{{ __('With Us') }}</span>
                    </p>
                </div>
            </section>

            {{-- Contact Info + Inquiry Form Grid --}}
            <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16">
                <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:items-start">
                    {{-- Left Column: Contact Details --}}
                    <aside class="space-y-6 lg:col-span-4">
                        <div>
                            <div class="inline-flex items-center gap-2.5 text-xs font-bold uppercase tracking-widest text-zinc-600 dark:text-zinc-400">
                                <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                                <span>{{ __('Our Contact Information') }}</span>
                                <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                            </div>

                            <h2 class="mt-3 text-2xl font-extrabold tracking-tight text-zinc-950 dark:text-white">
                                {{ __("Let's Talk About Your Next Project") }}
                            </h2>

                            <p class="mt-2 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">
                                {{ __('Reach out directly through any of the channels below, or complete the form to request a consultation and site inspection.') }}
                            </p>
                        </div>

                        <div class="space-y-4">
                            <div class="flex items-start gap-3.5">
                                <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950 shadow-xs">
                                    <flux:icon.map-pin class="size-5" />
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Our Address') }}</p>
                                    <p class="mt-0.5 text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                                        65 National Road, Morong, 1860 Rizal, Calabarzon, Philippines
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-start gap-3.5">
                                <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950 shadow-xs">
                                    <flux:icon.phone class="size-5" />
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Phone') }}</p>
                                    <p class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">+63 912 345 6789</p>
                                    <p class="text-[11px] text-zinc-500 dark:text-zinc-500">{{ __('Available Mon–Sat, 8:00 AM – 5:00 PM') }}</p>
                                </div>
                            </div>

                            <div class="flex items-start gap-3.5">
                                <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950 shadow-xs">
                                    <flux:icon.envelope class="size-5" />
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Email') }}</p>
                                    <p class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">jgnorabuilders@gmail.com</p>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                            <p class="text-xs font-bold uppercase tracking-wider text-zinc-900 dark:text-[#FFE000]">
                                {{ __('What Happens Next?') }}
                            </p>
                            <ul class="mt-3 space-y-2 text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                                <li class="flex items-start gap-2">
                                    <flux:icon.check-circle class="mt-0.5 size-4 shrink-0 text-[#D4A800]" />
                                    <span>{{ __('Pick your preferred dates and time slot (morning, afternoon, or anytime).') }}</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <flux:icon.check-circle class="mt-0.5 size-4 shrink-0 text-[#D4A800]" />
                                    <span>{{ __('We check staff availability and send an appointment update straight to your email.') }}</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <flux:icon.check-circle class="mt-0.5 size-4 shrink-0 text-[#D4A800]" />
                                    <span>{{ __('Our team reviews your scope and deploys an engineer or technician for your visit.') }}</span>
                                </li>
                            </ul>
                        </div>
                    </aside>

                    {{-- Right Column: Standard Inquiry Form Card --}}
                    <div class="lg:col-span-8">
                        <div class="rounded-2xl border border-zinc-200/90 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-800 dark:bg-zinc-900">
                            <div class="border-b border-zinc-100 pb-5 dark:border-zinc-800">
                                <div class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-widest text-zinc-500 dark:text-zinc-400">
                                    <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                                    <span>{{ __('Send an Inquiry') }}</span>
                                    <span class="h-0.5 w-6 bg-[#FFE000]"></span>
                                </div>
                                <h2 class="mt-2 text-2xl font-bold tracking-tight text-zinc-950 dark:text-white">
                                    {{ __('Inquiry Form') }}
                                </h2>
                                <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                                    {{ __('Fields marked with * are required.') }}
                                </p>
                            </div>

                            @if (session('status') || session('success'))
                                <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-300">
                                    {{ session('status') ?? session('success') }}
                                </div>
                            @endif

                            <form
                                action="/inquire"
                                method="POST"
                                x-data="{ submitting: false }"
                                @submit="submitting = true"
                                class="mt-6 space-y-6"
                            >
                                @csrf

                                {{-- Client Information --}}
                                <div>
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                        {{ __('Personal Information') }}
                                    </h3>

                                    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <flux:input
                                            name="name"
                                            :label="__('Full Name*')"
                                            :value="old('name')"
                                            type="text"
                                            required
                                            placeholder="Juan Dela Cruz"
                                        />

                                        <flux:input
                                            name="email"
                                            :label="__('Email Address*')"
                                            :value="old('email')"
                                            type="email"
                                            required
                                            placeholder="juan@example.com"
                                        />

                                        <flux:input
                                            name="phone"
                                            :label="__('Phone Number*')"
                                            :value="old('phone')"
                                            type="text"
                                            required
                                            placeholder="09XX XXX XXXX"
                                        />

                                        <flux:input
                                            name="address"
                                            :label="__('Address*')"
                                            :value="old('address')"
                                            type="text"
                                            required
                                            placeholder="Street, Barangay, City"
                                        />
                                    </div>
                                </div>

                                {{-- Services Needed --}}
                                <div class="border-t border-zinc-100 pt-6 dark:border-zinc-800">
                                    <label class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                                        {{ __('Services Needed*') }}
                                    </label>
                                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Select one or more services for your project.') }}
                                    </p>

                                    <div class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                        @foreach ($services as $service)
                                            @php($isChecked = in_array($service->id, old('services', [])))
                                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-zinc-200 px-3.5 py-2.5 text-sm transition hover:border-[#FFE000] has-[:checked]:border-[#FFE000] has-[:checked]:bg-[#FFE000]/10 dark:border-zinc-700 dark:has-[:checked]:bg-[#FFE000]/15">
                                                <input
                                                    type="checkbox"
                                                    name="services[]"
                                                    value="{{ $service->id }}"
                                                    @checked($isChecked)
                                                    class="size-4 rounded border-zinc-300 accent-[#FFE000] focus:ring-[#FFE000]"
                                                />
                                                <span class="font-medium text-zinc-800 dark:text-zinc-200">
                                                    {{ $service->service_name }}
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>

                                    @error('services')
                                        <p class="mt-2 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                                    @enderror
                                </div>

                                {{-- Preferred Schedule --}}
                                <div class="border-t border-zinc-100 pt-6 dark:border-zinc-800">
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                        {{ __('Preferred Schedule') }}
                                    </h3>

                                    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <flux:input
                                            name="first_date"
                                            :label="__('First Choice Date*')"
                                            :value="old('first_date')"
                                            type="date"
                                            min="{{ now()->addDay()->format('Y-m-d') }}"
                                            required
                                        />

                                        <flux:input
                                            name="second_date"
                                            :label="__('Second Choice Date')"
                                            :value="old('second_date')"
                                            type="date"
                                            min="{{ now()->addDay()->format('Y-m-d') }}"
                                        />
                                    </div>

                                    <div class="mt-4">
                                        <span class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                                            {{ __('Preferred Time (for both dates)*') }}
                                        </span>

                                        <div class="mt-2.5 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                                            @foreach ([
                                                'morning' => ['label' => __('Morning'), 'hint' => '8:00 AM – 12:00 PM'],
                                                'afternoon' => ['label' => __('Afternoon'), 'hint' => '1:00 PM – 5:00 PM'],
                                                'anytime' => ['label' => __('Anytime'), 'hint' => __('Flexible schedule')],
                                            ] as $value => $option)
                                                <label class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-zinc-200 px-3.5 py-2.5 transition hover:border-[#FFE000] has-[:checked]:border-[#FFE000] has-[:checked]:bg-[#FFE000]/10 dark:border-zinc-700 dark:has-[:checked]:bg-[#FFE000]/15">
                                                    <input
                                                        type="radio"
                                                        name="preferred_time"
                                                        value="{{ $value }}"
                                                        @checked(old('preferred_time', 'anytime') === $value)
                                                        class="size-4 accent-[#FFE000]"
                                                    />
                                                    <span class="leading-tight">
                                                        <span class="block text-sm font-semibold text-zinc-900 dark:text-white">{{ $option['label'] }}</span>
                                                        <span class="block text-[11px] text-zinc-500 dark:text-zinc-400">{{ $option['hint'] }}</span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>

                                        @error('preferred_time')
                                            <p class="mt-2 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                {{-- Project Description --}}
                                <div class="border-t border-zinc-100 pt-6 dark:border-zinc-800">
                                    <flux:textarea
                                        name="job_description"
                                        :label="__('Project / Inquiry Description*')"
                                        rows="4"
                                        required
                                        :placeholder="__('Tell us about your project, scope, location notes, or specific requirements...')"
                                    >{{ old('job_description') }}</flux:textarea>
                                </div>

                                {{-- Submit Button --}}
                                <div class="pt-2">
                                    <button
                                        type="submit"
                                        :disabled="submitting"
                                        class="inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#FFE000] px-5 py-3 text-sm font-bold text-zinc-950 shadow-sm transition hover:bg-[#F2D200] active:bg-[#E6C700] focus:outline-hidden focus:ring-2 focus:ring-[#FFE000] focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus:ring-offset-zinc-900"
                                    >
                                        <flux:icon.paper-airplane x-show="! submitting" class="size-4" />
                                        <svg
                                            x-show="submitting"
                                            x-cloak
                                            class="size-4 animate-spin text-zinc-950"
                                            xmlns="http://www.w3.org/2000/svg"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            aria-hidden="true"
                                        >
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <span x-show="! submitting">{{ __('Submit Inquiry') }}</span>
                                        <span x-show="submitting" x-cloak>{{ __('Submitting Inquiry...') }}</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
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

        @if (session('inquiry_submitted'))
            @php($submitted = session('inquiry_submitted'))
            <div
                x-data="{ open: true }"
                x-show="open"
                x-on:keydown.escape.window="open = false"
                x-transition.opacity
                role="dialog"
                aria-modal="true"
                aria-labelledby="inquiry-submitted-title"
                data-test="inquiry-submitted-modal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
            >
                <div
                    @click.outside="open = false"
                    x-transition
                    class="relative w-full max-w-lg overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-2xl dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <div class="h-1.5 w-full bg-[#FFE000]"></div>

                    <button
                        type="button"
                        @click="open = false"
                        aria-label="{{ __('Close modal') }}"
                        class="absolute right-4 top-5 inline-flex size-8 cursor-pointer items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-white"
                    >
                        <flux:icon.x-mark class="size-5" />
                    </button>

                    <div class="p-6 sm:p-8">
                        <div class="flex items-start gap-4 pr-8">
                            @if ($submitted['scheduled'])
                                <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300">
                                    <flux:icon.check-circle class="size-7" />
                                </div>
                            @else
                                <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000]/30 text-zinc-950 dark:bg-[#FFE000]/20 dark:text-[#FFE000]">
                                    <flux:icon.clock class="size-7" />
                                </div>
                            @endif

                            <div>
                                <h2 id="inquiry-submitted-title" class="text-xl font-extrabold tracking-tight text-zinc-950 dark:text-white">
                                    {{ $submitted['scheduled'] ? __('Inquiry Submitted & Scheduled!') : __('Inquiry Received!') }}
                                </h2>
                                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                                    @if ($submitted['scheduled'])
                                        {{ __('Thank you, :name! Your project inquiry has been submitted and your appointment slot is reserved.', ['name' => $submitted['client_name']]) }}
                                    @else
                                        {{ __('Thank you, :name! We received your inquiry, though your preferred time slots are currently full.', ['name' => $submitted['client_name']]) }}
                                    @endif
                                </p>
                            </div>
                        </div>

                        <div class="mt-5 space-y-3 rounded-xl border border-zinc-200/80 bg-zinc-50 p-4 text-sm dark:border-zinc-800 dark:bg-zinc-800/60">
                            @if ($submitted['scheduled'] && $submitted['scheduled_date'])
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                        {{ __('Scheduled Appointment') }}
                                    </p>
                                    <p class="mt-0.5 font-bold text-zinc-950 dark:text-white">
                                        {{ $submitted['scheduled_date'] }}
                                    </p>
                                    @if ($submitted['scheduled_time'])
                                        <p class="text-xs text-zinc-600 dark:text-zinc-300">
                                            {{ $submitted['scheduled_time'] }}
                                        </p>
                                    @endif
                                </div>
                            @endif

                            @if (! empty($submitted['services']))
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                        {{ __('Selected Services') }}
                                    </p>
                                    <p class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ implode(', ', $submitted['services']) }}
                                    </p>
                                </div>
                            @endif

                            <div class="flex items-start gap-2 border-t border-zinc-200/80 pt-3 text-xs text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                                <flux:icon.envelope class="mt-0.5 size-4 shrink-0 text-[#D4A800]" />
                                <span>
                                    {{ __('A confirmation email with your booking management link has been queued for :email.', ['email' => $submitted['client_email']]) }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-6 flex flex-col-reverse gap-2.5 sm:flex-row sm:justify-end">
                            <a
                                href="{{ route('home') }}"
                                class="inline-flex items-center justify-center rounded-xl border border-zinc-300 px-4 py-2.5 text-sm font-semibold text-zinc-800 transition hover:border-zinc-950 dark:border-zinc-700 dark:text-zinc-200 dark:hover:border-white"
                            >
                                {{ __('Back to Home') }}
                            </a>
                            <button
                                type="button"
                                @click="open = false"
                                class="inline-flex cursor-pointer items-center justify-center rounded-xl bg-[#FFE000] px-5 py-2.5 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
                            >
                                {{ __('Done') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @fluxScripts
    </body>
</html>
