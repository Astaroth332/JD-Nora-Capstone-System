<x-layouts::auth.branded :title="__('Forgot password')">
    <div class="flex flex-col gap-6">
        <div>
            <a
                href="{{ route('login') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-lg bg-[#FFE000] px-3 py-1.5 text-xs font-semibold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
            >
                <flux:icon.arrow-uturn-left class="size-3.5" />
                <span>{{ __('Return') }}</span>
            </a>
        </div>

        <div class="flex flex-col items-center text-center">
            <img
                src="{{ asset('images/logo.png') }}"
                alt="JG Nora Builders"
                class="mx-auto h-20 w-auto object-contain sm:h-24 dark:invert"
            />

            <h1 class="mt-4 text-2xl font-bold tracking-tight text-zinc-950 dark:text-white">
                {{ __('Forgot password') }}
            </h1>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('Enter your email to receive a password reset link') }}
            </p>
        </div>

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-5">
            @csrf

            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autofocus
                :placeholder="__('Enter your email')"
            />

            <button
                type="submit"
                data-test="email-password-reset-link-button"
                class="w-full cursor-pointer rounded-xl bg-[#FFE000] px-4 py-2.5 text-sm font-semibold text-zinc-950 shadow-sm transition hover:bg-[#F2D200] active:bg-[#E6C700] focus:outline-hidden focus:ring-2 focus:ring-[#FFE000] focus:ring-offset-2 dark:focus:ring-offset-zinc-900"
            >
                {{ __('Email password reset link') }}
            </button>
        </form>

        <div class="text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Or, return to') }}</span>
            <a
                href="{{ route('login') }}"
                wire:navigate
                class="ms-1 font-semibold text-[#C89F00] transition hover:text-[#9E7D00] dark:text-[#FFE000] dark:hover:text-[#FFF066]"
            >
                {{ __('log in') }}
            </a>
        </div>
    </div>
</x-layouts::auth.branded>
