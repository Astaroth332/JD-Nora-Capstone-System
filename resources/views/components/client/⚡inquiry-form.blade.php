<?php

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Services\BookingCommitService;
use App\Services\BookingNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $address = '';

    public string $city = '';

    /**
     * @var array<int, int|string>
     */
    public array $selectedServices = [];

    public string $firstDate = '';

    public string $secondDate = '';

    public string $preferredTime = 'anytime';

    public string $jobDescription = '';

    public bool $showConfirmationModal = false;

    /**
     * @var array{
     *     client_email: string
     * }|null
     */
    public ?array $confirmationSummary = null;

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function activeServices(): Collection
    {
        return Service::query()
            ->where('is_active', true)
            ->orderBy('service_name')
            ->get(['id', 'service_name']);
    }

    public function updatedFirstDate(): void
    {
        $this->validateNotSunday('firstDate', $this->firstDate);
    }

    public function updatedSecondDate(): void
    {
        $this->validateNotSunday('secondDate', $this->secondDate);
    }

    public function submit(
        BookingCommitService $bookingCommitService,
        BookingNotificationService $notificationService,
    ): void {
        $notSunday = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->isSundayDate($value)) {
                $fail(__('We are closed on Sundays. Please select a date from Monday to Saturday.'));
            }
        };

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:120'],
            'selectedServices' => ['required', 'array', 'min:1'],
            'selectedServices.*' => ['integer', 'exists:services,id'],
            'firstDate' => ['required', 'date', 'after:today', $notSunday],
            'secondDate' => ['nullable', 'date', 'after:today', 'different:firstDate', $notSunday],
            'preferredTime' => ['required', Rule::in(['morning', 'afternoon', 'anytime'])],
            'jobDescription' => ['required', 'string', 'max:3000'],
        ], [
            'selectedServices.required' => __('Please select at least one service.'),
            'selectedServices.min' => __('Please select at least one service.'),
            'city.required' => __('Please enter your city or municipality for scheduling.'),
        ]);

        [$client, $inquiry] = DB::transaction(function () use ($validated): array {
            $client = Client::updateOrCreate(
                ['email' => $validated['email']],
                [
                    'name' => $validated['name'],
                    'phone' => $validated['phone'],
                    'address' => $validated['address'],
                ]
            );

            $inquiry = Inquiry::create([
                'client_id' => $client->id,
                'city' => trim($validated['city']),
                'first_date_choice' => CarbonImmutable::parse($validated['firstDate'])->toDateString(),
                'second_date_choice' => filled($validated['secondDate'] ?? null)
                    ? CarbonImmutable::parse($validated['secondDate'])->toDateString()
                    : null,
                'preferred_time' => $validated['preferredTime'],
                'job_description' => $validated['jobDescription'],
                'status' => 'pending',
            ]);

            $inquiry->services()->attach(array_map('intval', $validated['selectedServices']));

            return [$client, $inquiry];
        });

        $result = $bookingCommitService->bookInquiry(
            inquiry: $inquiry,
            serviceIds: $validated['selectedServices'],
            city: trim($validated['city']),
            preferredSlots: $this->buildPreferredSlots(),
            bookingNotes: $validated['jobDescription'],
        );

        $notificationService->notifyNewBooking($inquiry, $result['appointments'], $result['email_summary']);

        $this->confirmationSummary = [
            'client_email' => $client->email,
        ];

        $this->reset([
            'name',
            'email',
            'phone',
            'address',
            'city',
            'selectedServices',
            'firstDate',
            'secondDate',
            'jobDescription',
        ]);
        $this->preferredTime = 'anytime';

        $this->showConfirmationModal = true;
    }

    /**
     * Build ordered preferred slots from 1st/2nd date choices and preferred arrival period.
     *
     * @return list<array{choice: int, date: string, period: string}>
     */
    protected function buildPreferredSlots(): array
    {
        $periods = $this->preferredTime === 'anytime'
            ? array_keys(Appointment::SLOT_TIMES)
            : (isset(Appointment::SLOT_TIMES[$this->preferredTime]) ? [$this->preferredTime] : array_keys(Appointment::SLOT_TIMES));

        $slots = [];

        if ($this->hasValidDate($this->firstDate)) {
            $first = CarbonImmutable::parse($this->firstDate)->toDateString();

            foreach ($periods as $period) {
                $slots[] = [
                    'choice' => 1,
                    'date' => $first,
                    'period' => $period,
                ];
            }
        }

        if ($this->hasValidDate($this->secondDate) && $this->secondDate !== $this->firstDate) {
            $second = CarbonImmutable::parse($this->secondDate)->toDateString();

            foreach ($periods as $period) {
                $slots[] = [
                    'choice' => 2,
                    'date' => $second,
                    'period' => $period,
                ];
            }
        }

        return $slots;
    }

    protected function hasValidDate(string $date): bool
    {
        $trimmed = trim($date);

        if ($trimmed === '') {
            return false;
        }

        try {
            CarbonImmutable::parse($trimmed);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    protected function isSundayDate(string $date): bool
    {
        $trimmed = trim($date);

        if ($trimmed === '') {
            return false;
        }

        try {
            return CarbonImmutable::parse($trimmed)->isSunday();
        } catch (Throwable) {
            return false;
        }
    }

    protected function validateNotSunday(string $field, string $value): void
    {
        $this->resetErrorBag($field);

        if ($this->isSundayDate($value)) {
            $this->addError($field, __('We are closed on Sundays. Please select a date from Monday to Saturday.'));
        }
    }
}; ?>

<div>
    <form wire:submit="submit" class="mt-6 space-y-6">
        {{-- Client Information --}}
        <div>
            <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                {{ __('Personal Information') }}
            </h3>

            <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:input
                    wire:model="name"
                    name="name"
                    :label="__('Full Name*')"
                    type="text"
                    required
                    placeholder="Juan Dela Cruz"
                />

                <flux:input
                    wire:model="email"
                    name="email"
                    :label="__('Email Address*')"
                    type="email"
                    required
                    placeholder="juan@example.com"
                />

                <flux:input
                    wire:model="phone"
                    name="phone"
                    :label="__('Phone Number*')"
                    type="text"
                    required
                    placeholder="09XX XXX XXXX"
                />

                <flux:input
                    wire:model="city"
                    name="city"
                    :label="__('City / Municipality*')"
                    type="text"
                    required
                    placeholder="e.g., Morong, Antipolo, Tanay"
                />

                <div class="sm:col-span-2">
                    <flux:input
                        wire:model="address"
                        name="address"
                        :label="__('Street / Barangay Address*')"
                        type="text"
                        required
                        placeholder="House No., Street, Barangay"
                    />
                </div>
            </div>
        </div>

        {{-- Services Needed --}}
        <div class="border-t border-zinc-100 pt-6 dark:border-zinc-800">
            <label class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                {{ __('Services Needed*') }}
            </label>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Select one or more services for your project.') }}
            </p>

            <div class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                @foreach ($this->activeServices as $service)
                    <label
                        wire:key="inquiry-service-{{ $service->id }}"
                        class="flex cursor-pointer items-center gap-3 rounded-xl border border-zinc-200 px-3.5 py-2.5 text-sm transition hover:border-[#FFE000] has-[:checked]:border-[#FFE000] has-[:checked]:bg-[#FFE000]/10 dark:border-zinc-700 dark:has-[:checked]:bg-[#FFE000]/15"
                    >
                        <input
                            type="checkbox"
                            wire:model="selectedServices"
                            value="{{ $service->id }}"
                            class="size-4 rounded border-zinc-300 accent-[#FFE000] focus:ring-[#FFE000]"
                        />
                        <span class="font-medium text-zinc-800 dark:text-zinc-200">
                            {{ $service->service_name }}
                        </span>
                    </label>
                @endforeach
            </div>

            @error('selectedServices')
                <p class="mt-2 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror
        </div>

        {{-- Preferred Schedule --}}
        <div class="border-t border-zinc-100 pt-6 dark:border-zinc-800">
            <h3 class="text-xs font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                {{ __('Preferred Schedule') }}
            </h3>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Available Monday to Saturday (closed on Sundays).') }}
            </p>

            <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:input
                    wire:model.live="firstDate"
                    :loading="false"
                    :label="__('First Choice Date*')"
                    type="date"
                    min="{{ now()->addDay()->format('Y-m-d') }}"
                    required
                />

                <flux:input
                    wire:model.live="secondDate"
                    :loading="false"
                    :label="__('Second Choice Date')"
                    type="date"
                    min="{{ now()->addDay()->format('Y-m-d') }}"
                />
            </div>

            <div class="mt-4">
                <span class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                    {{ __('Preferred Time (for both dates)*') }}
                </span>

                <div class="mt-2.5 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                    @foreach ([
                        'morning' => ['label' => __('Morning'), 'hint' => '8:00 AM – 12:00 PM'],
                        'afternoon' => ['label' => __('Afternoon'), 'hint' => '1:00 PM – 5:00 PM'],
                        'anytime' => ['label' => __('Anytime'), 'hint' => __('Flexible schedule')],
                    ] as $value => $option)
                        <label
                            wire:key="preferred-time-{{ $value }}"
                            class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-zinc-200 px-3.5 py-2.5 transition hover:border-[#FFE000] has-[:checked]:border-[#FFE000] has-[:checked]:bg-[#FFE000]/10 dark:border-zinc-700 dark:has-[:checked]:bg-[#FFE000]/15"
                        >
                            <input
                                type="radio"
                                wire:model="preferredTime"
                                name="preferred_time"
                                value="{{ $value }}"
                                class="size-4 accent-[#FFE000]"
                            />
                            <span class="leading-tight">
                                <span class="block text-sm font-semibold text-zinc-900 dark:text-white">{{ $option['label'] }}</span>
                                <span class="block text-[11px] text-zinc-500 dark:text-zinc-400">{{ $option['hint'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>

                @error('preferredTime')
                    <p class="mt-2 text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Project Description --}}
        <div class="border-t border-zinc-100 pt-6 dark:border-zinc-800">
            <flux:textarea
                wire:model="jobDescription"
                :label="__('Project / Inquiry Description*')"
                rows="4"
                required
                :placeholder="__('Tell us about your project, scope, location notes, or specific requirements...')"
            />
        </div>

        {{-- Submit Button --}}
        <div class="pt-2">
            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="submit"
                data-test="submit-inquiry-button"
                class="inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-[#FFE000] px-5 py-3 text-sm font-bold text-zinc-950 shadow-sm transition hover:bg-[#F2D200] active:bg-[#E6C700] focus:outline-hidden focus:ring-2 focus:ring-[#FFE000] focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus:ring-offset-zinc-900"
            >
                <flux:icon.paper-airplane wire:loading.remove wire:target="submit" class="size-4" />
                <span wire:loading.remove wire:target="submit">{{ __('Submit Inquiry') }}</span>
                <span wire:loading wire:target="submit">{{ __('Booking Your Visit...') }}</span>
            </button>
        </div>
    </form>

    {{-- Livewire Submission Confirmation Modal --}}
    <flux:modal wire:model="showConfirmationModal" class="w-full max-w-md p-6 sm:p-7">
        @if ($confirmationSummary)
            <div data-test="inquiry-submitted-modal" class="space-y-4">
                <div class="flex items-start gap-3 pr-8">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300">
                        <flux:icon.check-circle class="size-6" />
                    </div>

                    <div>
                        <h2 class="text-xl font-extrabold tracking-tight text-zinc-950 dark:text-white">
                            {{ __('Inquiry Submitted!') }}
                        </h2>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                            {{ __('Thank you for reaching out to :app.', ['app' => config('app.name')]) }}
                        </p>
                    </div>
                </div>

                <div class="flex items-start gap-2 rounded-xl border border-zinc-200/80 bg-zinc-50 p-3.5 text-xs text-zinc-600 dark:border-zinc-800 dark:bg-zinc-800/60 dark:text-zinc-300">
                    <flux:icon.envelope class="mt-0.5 size-4 shrink-0 text-[#D4A800]" />
                    <span>
                        {{ __('Check your email (:email) for more information and to view your scheduled date(s).', ['email' => $confirmationSummary['client_email']]) }}
                    </span>
                </div>

                <div class="flex justify-end pt-1">
                    <button
                        type="button"
                        wire:click="$set('showConfirmationModal', false)"
                        data-test="close-confirmation-modal"
                        class="inline-flex cursor-pointer items-center justify-center rounded-xl bg-[#FFE000] px-5 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
                    >
                        {{ __('Close') }}
                    </button>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
