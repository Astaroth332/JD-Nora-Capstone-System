<x-layouts::guest :title="__('Link Invalid or Expired')">
    <section class="mx-auto flex max-w-2xl flex-col items-center px-4 py-20 text-center sm:px-6">
        <div class="flex size-16 items-center justify-center rounded-2xl bg-[#FFE000] text-zinc-950 shadow-sm">
            <flux:icon.lock-closed class="size-8" />
        </div>

        <h1 class="mt-6 text-2xl font-extrabold tracking-tight text-zinc-950 sm:text-3xl dark:text-white">
            {{ __('This Booking Link Is Invalid or Has Expired') }}
        </h1>

        <p class="mt-3 max-w-lg text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">
            {{ __('For your security, inquiry and appointment management links expire automatically after your scheduled visit. If you need assistance with an existing booking or want to schedule a new inquiry, please reach out to our team directly.') }}
        </p>

        <div class="mt-6 w-full max-w-md rounded-2xl border border-zinc-200 bg-white p-5 text-left text-xs text-zinc-600 shadow-xs dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300">
            <p class="font-bold text-zinc-950 dark:text-white">{{ __('JG-Nora Builders Office') }}</p>
            <p class="mt-1">65 National Road, Morong, 1860 Rizal, Calabarzon, Philippines</p>
            <p class="mt-1">{{ __('Phone:') }} +63 912 345 6789 &bull; {{ __('Email:') }} jgnorabuilders@gmail.com</p>
        </div>

        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            <a
                href="{{ route('home') }}"
                class="rounded-xl border border-zinc-300 bg-white px-5 py-2.5 text-sm font-semibold text-zinc-900 transition hover:border-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:hover:border-white"
            >
                {{ __('Back to Home') }}
            </a>

            <a
                href="{{ route('inquiry-form') }}"
                class="inline-flex items-center gap-2 rounded-xl bg-[#FFE000] px-5 py-2.5 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
            >
                <span>{{ __('Submit a New Inquiry') }}</span>
                <flux:icon.arrow-right class="size-4" />
            </a>
        </div>
    </section>
</x-layouts::guest>
