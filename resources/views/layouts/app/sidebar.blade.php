<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen bg-[#F5F5F5] text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
    <flux:sidebar sticky collapsible="mobile"
        class="border-e border-zinc-900 bg-black text-white">
        <flux:sidebar.header class="justify-between px-1 py-2">
            <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2">
                <img
                    src="{{ asset('images/logo.png') }}"
                    alt="JG Nora Builders"
                    class="h-12 w-auto object-contain mix-blend-lighten [filter:invert(1)_brightness(0.88)_sepia(1)_saturate(12)_hue-rotate(8deg)_brightness(1.12)]"
                />
            </a>
            <flux:sidebar.collapse class="text-zinc-400 hover:text-white lg:hidden" />
        </flux:sidebar.header>

        <nav class="flex flex-1 flex-col gap-5 px-1">
            <div class="space-y-1">
                <a
                    href="{{ route('dashboard') }}"
                    wire:navigate
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('dashboard'),
                        'text-zinc-200 hover:bg-white/10 hover:text-white' => ! request()->routeIs('dashboard'),
                    ])
                >
                    <flux:icon.home class="size-5 shrink-0" />
                    <span>{{ __('Dashboard') }}</span>
                </a>
            </div>

            <div class="space-y-1.5">
                <p class="px-3 text-xs font-semibold tracking-wide text-[#E6C24C]">
                    {{ __('Main Management') }}
                </p>

                @can('manage-users')
                    <a
                        href="{{ route('users') }}"
                        wire:navigate
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('users'),
                            'text-zinc-200 hover:bg-white/10 hover:text-white' => ! request()->routeIs('users'),
                        ])
                    >
                        <flux:icon.users class="size-5 shrink-0" />
                        <span>{{ __('User Management') }}</span>
                    </a>
                @endcan

                @can('manage-appointments')
                    <a
                        href="{{ route('appointments') }}"
                        wire:navigate
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('appointments'),
                            'text-zinc-200 hover:bg-white/10 hover:text-white' => ! request()->routeIs('appointments'),
                        ])
                    >
                        <flux:icon.calendar-days class="size-5 shrink-0" />
                        <span>{{ __('Appointment Management') }}</span>
                    </a>
                @endcan

                @can('manage-staff-tasks')
                    <a
                        href="{{ route('tasks') }}"
                        wire:navigate
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('tasks'),
                            'text-zinc-200 hover:bg-white/10 hover:text-white' => ! request()->routeIs('tasks'),
                        ])
                    >
                        <flux:icon.clipboard-document-list class="size-5 shrink-0" />
                        <span>{{ __('Task Management') }}</span>
                    </a>
                @endcan

                @can('manage-suppliers')
                    <a
                        href="{{ route('suppliers') }}"
                        wire:navigate
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('suppliers'),
                            'text-zinc-200 hover:bg-white/10 hover:text-white' => ! request()->routeIs('suppliers'),
                        ])
                    >
                        <flux:icon.truck class="size-5 shrink-0" />
                        <span>{{ __('Supplier Management') }}</span>
                    </a>
                @endcan

                @can('manage-products')
                    <a
                        href="{{ route('products') }}"
                        wire:navigate
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                            'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('products'),
                            'text-zinc-200 hover:bg-white/10 hover:text-white' => ! request()->routeIs('products'),
                        ])
                    >
                        <flux:icon.cube class="size-5 shrink-0" />
                        <span>{{ __('Product Management') }}</span>
                    </a>
                @endcan

            </div>

            <div class="space-y-1.5">
                <p class="px-3 text-xs font-semibold tracking-wide text-[#E6C24C]">
                    {{ __('System') }}
                </p>

                <a
                    href="{{ route('profile.edit') }}"
                    wire:navigate
                    @class([
                        'flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition',
                        'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('profile.edit', 'appearance.edit', 'security.edit'),
                        'text-zinc-200 hover:bg-white/10 hover:text-white' => ! request()->routeIs('profile.edit', 'appearance.edit', 'security.edit'),
                    ])
                >
                    <flux:icon.cog-6-tooth class="size-5 shrink-0" />
                    <span>{{ __('Settings') }}</span>
                </a>
            </div>

            <div class="mt-auto pt-4">
                <div class="relative overflow-hidden rounded-2xl border border-zinc-800 bg-zinc-900">
                    <img
                        src="{{ asset('images/sidebar-construction.jpg') }}"
                        alt="JG-Nora Builders Construction"
                        class="h-44 w-full object-cover opacity-80"
                    />
                    <div class="absolute inset-0 bg-gradient-to-t from-black via-black/65 to-transparent"></div>
                    <div class="absolute inset-x-0 bottom-0 p-3.5 text-white">
                        <p class="text-sm font-bold leading-snug">
                            {{ __('Build Your Dreams with JG-Nora Builders') }}
                        </p>
                        <p class="mt-1 text-[11px] leading-relaxed text-zinc-300">
                            {{ __('Quality Construction. Reliable Service. Lasting Value.') }}
                        </p>
                    </div>
                </div>
            </div>
        </nav>
    </flux:sidebar>

    <flux:header sticky class="min-h-[3.75rem] border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <flux:spacer />

        <div class="flex items-center gap-3">
            <livewire:notification-bell />

            <flux:dropdown position="bottom" align="end">
                <button
                    type="button"
                    class="flex items-center gap-2.5 rounded-lg px-2 py-1 text-left transition hover:bg-zinc-100 dark:hover:bg-zinc-800"
                    data-test="sidebar-menu-button"
                >
                    <flux:avatar
                        size="sm"
                        :name="auth()->user()->name"
                        :initials="auth()->user()->initials()"
                    />
                    <div class="hidden text-left leading-tight sm:block">
                        <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ auth()->user()->name }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ ucfirst(auth()->user()->role ?? 'user') }}</p>
                    </div>
                    <flux:icon.chevron-down class="size-4 text-zinc-500" />
                </button>

                <flux:menu>
                    <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                        <flux:avatar :name="auth()->user()->name" :initials="auth()->user()->initials()" />
                        <div class="grid flex-1 text-start text-sm leading-tight">
                            <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                            <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                        </div>
                    </div>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </div>
    </flux:header>

    {{ $slot }}

    @persist('toast')
    <flux:toast.group>
        <flux:toast />
    </flux:toast.group>
    @endpersist

    @fluxScripts
</body>

</html>
