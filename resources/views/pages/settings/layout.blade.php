<div class="mx-auto flex max-w-7xl flex-col gap-6 md:flex-row md:items-start">
    <aside class="w-full shrink-0 md:w-60">
        <nav
            aria-label="{{ __('Settings') }}"
            class="flex flex-row gap-1.5 overflow-x-auto rounded-2xl border border-zinc-200/90 bg-white p-2.5 shadow-xs md:flex-col dark:border-zinc-800 dark:bg-zinc-900"
        >
            <a
                href="{{ route('profile.edit') }}"
                wire:navigate
                @class([
                    'flex items-center gap-2.5 whitespace-nowrap rounded-xl px-3.5 py-2.5 text-sm font-medium transition',
                    'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('profile.edit'),
                    'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white' => ! request()->routeIs('profile.edit'),
                ])
            >
                <flux:icon.user class="size-4 shrink-0" />
                <span>{{ __('Profile') }}</span>
            </a>

            <a
                href="{{ route('security.edit') }}"
                wire:navigate
                @class([
                    'flex items-center gap-2.5 whitespace-nowrap rounded-xl px-3.5 py-2.5 text-sm font-medium transition',
                    'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('security.edit'),
                    'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white' => ! request()->routeIs('security.edit'),
                ])
            >
                <flux:icon.shield-check class="size-4 shrink-0" />
                <span>{{ __('Security') }}</span>
            </a>

            <a
                href="{{ route('appearance.edit') }}"
                wire:navigate
                @class([
                    'flex items-center gap-2.5 whitespace-nowrap rounded-xl px-3.5 py-2.5 text-sm font-medium transition',
                    'bg-[#FFE000] font-semibold text-zinc-950 shadow-xs' => request()->routeIs('appearance.edit'),
                    'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white' => ! request()->routeIs('appearance.edit'),
                ])
            >
                <flux:icon.paint-brush class="size-4 shrink-0" />
                <span>{{ __('Appearance') }}</span>
            </a>
        </nav>
    </aside>

    <div class="flex-1 rounded-2xl border border-zinc-200/90 bg-white p-6 shadow-xs sm:p-8 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-100 pb-4 dark:border-zinc-800">
            <h2 class="text-lg font-bold text-zinc-950 dark:text-white">{{ $heading ?? '' }}</h2>
            @if (filled($subheading ?? null))
                <p class="mt-0.5 text-sm text-zinc-500 dark:text-zinc-400">{{ $subheading }}</p>
            @endif
        </div>

        <div class="mt-6 w-full max-w-xl">
            {{ $slot }}
        </div>
    </div>
</div>
