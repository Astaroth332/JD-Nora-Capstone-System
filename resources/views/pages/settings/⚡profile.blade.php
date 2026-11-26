
<?php

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $fname = '';
    public string $lname = '';
    public string $email = '';
    public string $phone_number = '';
    public string $birthday = '';
    public string $address = '';

    /**
     * Load the authenticated user's information.
     */
    public function mount(): void
    {
        $user = Auth::user();

        $this->fname = $user->fname;
        $this->lname = $user->lname;
        $this->email = $user->email;
        $this->phone_number = $user->phone_number;
        $this->birthday = $user->birthday
            ? \Illuminate\Support\Carbon::parse($user->birthday)->toDateString()
            : '';
        $this->address = $user->address;
    }

    /**
     * Update the profile information.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(
            variant: 'success',
            text: __('Profile updated.')
        );
    }

    /**
     * Resend email verification notification.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail
            && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">
        {{ __('Profile settings') }}
    </flux:heading>

    <x-pages::settings.layout
        :heading="__('Profile')"
        :subheading="__('Update your personal information')"
    >
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">

            <!-- First Name -->
            <flux:input
                wire:model="fname"
                :label="__('First Name')"
                type="text"
                required
                autocomplete="given-name"
            />

            <!-- Last Name -->
            <flux:input
                wire:model="lname"
                :label="__('Last Name')"
                type="text"
                required
                autocomplete="family-name"
            />

            <!-- Email -->
            <div>
                <flux:input
                    wire:model="email"
                    :label="__('Email')"
                    type="email"
                    required
                    autocomplete="email"
                />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link
                                class="text-sm cursor-pointer"
                                wire:click.prevent="resendVerificationNotification"
                            >
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Phone Number -->
            <flux:input
                wire:model="phone_number"
                :label="__('Phone Number')"
                type="text"
                required
                autocomplete="tel"
                placeholder="09XXXXXXXXX"
            />

            <!-- Birthday -->
            <flux:input
                wire:model="birthday"
                :label="__('Birthday')"
                type="date"
                required
                autocomplete="bday"
            />

            <!-- Address -->
            <flux:input
                wire:model="address"
                :label="__('Address')"
                type="text"
                required
                autocomplete="street-address"
            />

            <!-- Save Button -->
            <div class="flex items-center gap-4">
                <flux:button
                    variant="primary"
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="updateProfileInformation"
                    data-test="update-profile-button"
                >
                    {{ __('Save') }}
                </flux:button>
            </div>

        </form>

        @if ($this->showDeleteUser)
            <livewire:pages::settings.delete-user-form />
        @endif

    </x-pages::settings.layout>
</section>
