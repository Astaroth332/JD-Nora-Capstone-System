<x-layouts::auth.branded :title="__('Log in')">
    <div class="flex flex-col gap-6">
        {{-- Top Return Button --}}
        <div>
            <a
                href="{{ route('home') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-lg bg-[#FFE000] px-3 py-1.5 text-xs font-semibold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
            >
                <flux:icon.arrow-uturn-left class="size-3.5" />
                <span>{{ __('Return') }}</span>
            </a>
        </div>

        {{-- Brand Logo & Heading --}}
        <div class="flex flex-col items-center text-center">
            <img
                src="{{ asset('images/logo.png') }}"
                alt="JG Nora Builders"
                class="mx-auto h-24 w-auto object-contain sm:h-28 dark:invert"
            />

            <h1 class="mt-5 text-2xl font-bold tracking-tight text-zinc-950 sm:text-3xl dark:text-white">
                {{ __('Welcome back') }}
            </h1>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('Login to your account') }}
            </p>
        </div>

        {{-- Session Status --}}
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-5">
            @csrf

            {{-- Email Address --}}
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                :placeholder="__('Enter your email')"
            />

            {{-- Password --}}
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Enter your password')"
                viewable
            />

            {{-- Remember Me & Forgot Password --}}
            <div class="flex items-center justify-between gap-2">
                <flux:checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

                @if (Route::has('password.request'))
                    <a
                        href="{{ route('password.request') }}"
                        wire:navigate
                        class="text-sm font-medium text-[#C89F00] transition hover:text-[#9E7D00] dark:text-[#FFE000] dark:hover:text-[#FFF066]"
                    >
                        {{ __('Forgot password?') }}
                    </a>
                @endif
            </div>

            {{-- Submit Button --}}
            <button
                type="submit"
                data-test="login-button"
                class="w-full cursor-pointer rounded-xl bg-[#FFE000] px-4 py-2.5 text-sm font-semibold text-zinc-950 shadow-sm transition hover:bg-[#F2D200] active:bg-[#E6C700] focus:outline-hidden focus:ring-2 focus:ring-[#FFE000] focus:ring-offset-2 dark:focus:ring-offset-zinc-900"
            >
                {{ __('Login') }}
            </button>
        </form>

        <p class="text-center text-xs text-zinc-500 dark:text-zinc-400">
            {{ __("Don't have an account? Please contact your administrator.") }}
        </p>
    </div>
</x-layouts::auth.branded>
