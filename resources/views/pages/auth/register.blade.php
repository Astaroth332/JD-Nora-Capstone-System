<x-layouts::auth.branded :title="__('Create Staff Account')" card-class="max-w-xl">
    <div class="flex flex-col gap-6">
        {{-- Top Return Button --}}
        <div>
            <a
                href="{{ route('dashboard') }}"
                wire:navigate
                class="inline-flex items-center gap-1.5 rounded-lg bg-[#FFE000] px-3 py-1.5 text-xs font-semibold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
            >
                <flux:icon.arrow-uturn-left class="size-3.5" />
                <span>{{ __('Return') }}</span>
            </a>
        </div>

        {{-- Heading --}}
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-zinc-950 sm:text-3xl dark:text-white">
                {{ __('Create Staff Account') }}
            </h1>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('Register a new JG-Nora staff member. They can log in using the email and password you set.') }}
            </p>
        </div>

        {{-- Session Status --}}
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-center text-sm font-medium text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-300">
                {{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4">
            @csrf

            {{-- First & Last Name --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:input
                    name="fname"
                    :label="__('First Name*')"
                    :value="old('fname')"
                    type="text"
                    required
                    autofocus
                    autocomplete="given-name"
                    :placeholder="__('Enter your first name')"
                />

                <flux:input
                    name="lname"
                    :label="__('Last Name*')"
                    :value="old('lname')"
                    type="text"
                    required
                    autocomplete="family-name"
                    :placeholder="__('Enter your last name')"
                />
            </div>

            {{-- Email Address --}}
            <flux:input
                name="email"
                :label="__('Email*')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
                :placeholder="__('Enter your email')"
            />

            {{-- Phone Number & Birthday --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:input
                    name="phone_number"
                    :label="__('Phone Number*')"
                    :value="old('phone_number')"
                    type="text"
                    required
                    autocomplete="tel"
                    :placeholder="__('09XXXXXXXXX')"
                />

                <flux:input
                    name="birthday"
                    :label="__('Birthday*')"
                    :value="old('birthday')"
                    type="date"
                    required
                    autocomplete="bday"
                />
            </div>

            {{-- Address --}}
            <flux:input
                name="address"
                :label="__('Address*')"
                :value="old('address')"
                type="text"
                required
                autocomplete="street-address"
                :placeholder="__('Enter your address')"
            />

            {{-- Password --}}
            <flux:input
                name="password"
                :label="__('Password*')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Enter your password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            {{-- Confirm Password --}}
            <flux:input
                name="password_confirmation"
                :label="__('Confirm Password*')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Enter your confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            {{-- Submit Button --}}
            <div class="pt-2">
                <button
                    type="submit"
                    data-test="register-user-button"
                    class="w-full cursor-pointer rounded-xl bg-[#FFE000] px-4 py-2.5 text-sm font-semibold text-zinc-950 shadow-sm transition hover:bg-[#F2D200] active:bg-[#E6C700] focus:outline-hidden focus:ring-2 focus:ring-[#FFE000] focus:ring-offset-2 dark:focus:ring-offset-zinc-900"
                >
                    {{ __('Create Account') }}
                </button>
            </div>
        </form>
    </div>
</x-layouts::auth.branded>
