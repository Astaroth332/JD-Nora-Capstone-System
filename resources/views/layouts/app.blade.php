<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="flex min-h-[calc(100vh-3.75rem)] flex-col bg-[#F5F5F5] p-0! dark:bg-zinc-950">
        <div class="flex-1 p-5 lg:p-7">
            {{ $slot }}
        </div>

        <footer class="mt-auto border-t border-zinc-200 bg-white px-6 py-3.5 text-xs text-zinc-600 dark:border-zinc-800 dark:bg-[#1A1A1A] dark:text-zinc-300">
            <div class="flex flex-col items-center justify-between gap-2 sm:flex-row">
                <p>&copy; {{ now()->year }} JG-Nora Builders. {{ __('All rights reserved.') }}</p>
                <div class="flex items-center gap-4 text-zinc-500 dark:text-zinc-400">
                    <span>{{ __('Privacy Policy') }}</span>
                    <span class="text-zinc-300 dark:text-zinc-600">|</span>
                    <span>{{ __('Terms of Service') }}</span>
                </div>
            </div>
        </footer>
    </flux:main>
</x-layouts::app.sidebar>
