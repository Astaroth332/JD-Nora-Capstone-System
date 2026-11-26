<x-layouts::auth.branded :title="__('Reset password')">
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
                {{ __('Reset password') }}
            </h1>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('Please enter your new password below') }}
            </p>
        </div>

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-5">
            @csrf

            <input type="hidden" name="token" value="{{ request()->route('token') }}">

            <flux:input
                name="email"
                value="{{ request('email') }}"
                :label="__('Email')"
                type="email"
                required
                autocomplete="email"
            />

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Enter your new password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm your new password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <button
                type="submit"
                data-test="reset-password-button"
                class="w-full cursor-pointer rounded-xl bg-[#FFE000] px-4 py-2.5 text-sm font-semibold text-zinc-950 shadow-sm transition hover:bg-[#F2D200] active:bg-[#E6C700] focus:outline-hidden focus:ring-2 focus:ring-[#FFE000] focus:ring-offset-2 dark:focus:ring-offset-zinc-900"
            >
                {{ __('Reset password') }}
            </button>
        </form>
    </div>
</x-layouts::auth.branded>
