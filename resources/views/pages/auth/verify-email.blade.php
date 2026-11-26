<x-layouts::auth.branded :title="__('Email verification')">
    <div class="flex flex-col gap-6">
        <div class="flex flex-col items-center text-center">
            <img
                src="{{ asset('images/logo.png') }}"
                alt="JG Nora Builders"
                class="mx-auto h-20 w-auto object-contain sm:h-24 dark:invert"
            />

            <h1 class="mt-4 text-2xl font-bold tracking-tight text-zinc-950 dark:text-white">
                {{ __('Verify your email') }}
            </h1>
            <p class="mt-2 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">
                {{ __('Please verify your email address by clicking on the link we just emailed to you.') }}
            </p>
        </div>

        @if (session('status') == 'verification-link-sent')
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-center text-sm font-medium text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-300">
                {{ __('A new verification link has been sent to the email address you provided during registration.') }}
            </div>
        @endif

        <div class="flex flex-col items-center gap-3">
            <form method="POST" action="{{ route('verification.send') }}" class="w-full">
                @csrf
                <button
                    type="submit"
                    class="w-full cursor-pointer rounded-xl bg-[#FFE000] px-4 py-2.5 text-sm font-semibold text-zinc-950 shadow-sm transition hover:bg-[#F2D200] active:bg-[#E6C700] focus:outline-hidden focus:ring-2 focus:ring-[#FFE000] focus:ring-offset-2 dark:focus:ring-offset-zinc-900"
                >
                    {{ __('Resend verification email') }}
                </button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button
                    type="submit"
                    data-test="logout-button"
                    class="cursor-pointer text-sm font-medium text-zinc-600 transition hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white"
                >
                    {{ __('Log out') }}
                </button>
            </form>
        </div>
    </div>
</x-layouts::auth.branded>
