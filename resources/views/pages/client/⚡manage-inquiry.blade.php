<?php

use App\Mail\BookingUpdateMail;
use App\Models\Appointment;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Manage Inquiry & Appointment')] class extends Component
{
    private const CUTOFF_NOTICE = 'Online editing, rescheduling, and cancellation close 24 hours before your scheduled appointment. Please contact our team directly for urgent changes.';

    private const SLOT_TAKEN_NOTICE = 'That schedule slot was just taken. Please pick another time.';

    #[Locked]
    public int $inquiryId;

    #[Locked]
    public ?int $expiresAt = null;

    public string $clientPhone = '';

    public string $clientAddress = '';

    public string $jobDescription = '';

    /** @var array<int, int|string> */
    public array $selectedServices = [];

    public string $newDate = '';

    public string $newPeriod = 'morning';

    public bool $showEditModal = false;

    public bool $showRescheduleModal = false;

    public bool $showCancelModal = false;

    public ?string $feedbackMessage = null;

    public string $feedbackType = 'success';

    public function mount(Inquiry $inquiry): void
    {
        $this->inquiryId = $inquiry->id;

        $expires = request()->query('expires');
        $this->expiresAt = is_numeric($expires) ? (int) $expires : null;

        $this->syncFormFields($inquiry->load(['client', 'services', 'appointment']));

        $this->newDate = now()->addDay()->toDateString();
    }

    #[Computed]
    public function inquiry(): Inquiry
    {
        return Inquiry::query()
            ->with(['client', 'services', 'appointment.assignedStaff'])
            ->findOrFail($this->inquiryId);
    }

    #[Computed]
    public function appointment(): ?Appointment
    {
        return $this->inquiry->appointment;
    }

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function allServices(): Collection
    {
        return Service::query()
            ->where('is_active', true)
            ->orderBy('service_name')
            ->get();
    }

    #[Computed]
    public function isLinkExpired(): bool
    {
        return $this->expiresAt !== null && now()->timestamp > $this->expiresAt;
    }

    #[Computed]
    public function isWithin24Hours(): bool
    {
        $appointment = $this->appointment;

        return $appointment !== null
            && ! in_array($appointment->status, ['completed', 'cancelled'], true)
            && $appointment->isWithinCutoff();
    }

    #[Computed]
    public function canEditDetails(): bool
    {
        if ($this->isLinkExpired) {
            return false;
        }

        return $this->inquiry->canEditDetails($this->appointment);
    }

    #[Computed]
    public function canRescheduleOrCancel(): bool
    {
        if ($this->isLinkExpired) {
            return false;
        }

        return $this->inquiry->canRescheduleOrCancel($this->appointment);
    }

    #[Computed]
    public function canModify(): bool
    {
        return $this->canEditDetails || $this->canRescheduleOrCancel;
    }

    #[Computed]
    public function cutoffNotice(): string
    {
        return __(self::CUTOFF_NOTICE);
    }

    /**
     * Compute real-time available slots over the next 14 days (Mon–Sat).
     *
     * @return array<int, array{date: string, formatted_date: string, period: string, label: string}>
     */
    #[Computed]
    public function availableSlots(): array
    {
        $availableStaffCount = User::query()->availableStaff()->count();

        if ($availableStaffCount === 0) {
            return [];
        }

        $appointment = $this->appointment;
        $startDay = CarbonImmutable::now()->addDay()->startOfDay();
        $endDay = $startDay->addDays(13);

        $activeAppointments = Appointment::query()
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->when($appointment !== null, fn ($query) => $query->where('id', '!=', $appointment->id))
            ->whereBetween('scheduled_date', [$startDay->toDateString(), $endDay->toDateString()])
            ->get(['id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);

        $slots = [];
        $day = $startDay;

        while ($day->lte($endDay)) {
            if (! $day->isSunday()) {
                $dateStr = $day->toDateString();

                foreach (Appointment::SLOT_TIMES as $period => $times) {
                    $isCurrentSlot = $appointment !== null
                        && $appointment->scheduled_date->toDateString() === $dateStr
                        && $appointment->start_time === $times['start'];

                    if ($isCurrentSlot) {
                        continue;
                    }

                    $overlapping = $activeAppointments->filter(
                        fn (Appointment $other): bool => $other->scheduled_date->toDateString() === $dateStr
                            && $other->start_time < $times['end']
                            && $other->end_time > $times['start']
                    );

                    $staffTaken = $appointment?->user_id !== null
                        && $overlapping->contains('user_id', $appointment->user_id);

                    if ($staffTaken || $overlapping->count() >= $availableStaffCount) {
                        continue;
                    }

                    $slots[] = [
                        'date' => $dateStr,
                        'formatted_date' => $day->format('D, M j, Y'),
                        'period' => $period,
                        'label' => $times['label'],
                    ];
                }
            }

            $day = $day->addDay();
        }

        return $slots;
    }

    /**
     * Real-time period availability for the currently picked date in the reschedule modal.
     *
     * @return array<string, array{label: string, available: bool, is_current: bool}>
     */
    #[Computed]
    public function selectedDateAvailability(): array
    {
        if ($this->newDate === '') {
            return [];
        }

        $availableStaffCount = User::query()->availableStaff()->count();
        $appointment = $this->appointment;

        $activeAppointments = Appointment::query()
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->when($appointment !== null, fn ($query) => $query->where('id', '!=', $appointment->id))
            ->whereDate('scheduled_date', $this->newDate)
            ->get(['id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);

        $result = [];

        foreach (Appointment::SLOT_TIMES as $period => $times) {
            $isCurrent = $appointment !== null
                && $appointment->scheduled_date->toDateString() === $this->newDate
                && $appointment->start_time === $times['start'];

            $overlapping = $activeAppointments->filter(
                fn (Appointment $other): bool => $other->start_time < $times['end']
                    && $other->end_time > $times['start']
            );

            $staffTaken = $appointment?->user_id !== null
                && $overlapping->contains('user_id', $appointment->user_id);

            $result[$period] = [
                'label' => $times['label'],
                'available' => $availableStaffCount > 0 && ! $staffTaken && $overlapping->count() < $availableStaffCount,
                'is_current' => $isCurrent,
            ];
        }

        return $result;
    }

    public function openEditModal(): void
    {
        if (! $this->canEditDetails) {
            return;
        }

        $this->resetValidation();
        $this->syncFormFields($this->inquiry);
        $this->showEditModal = true;
    }

    public function openRescheduleModal(): void
    {
        if (! $this->canRescheduleOrCancel) {
            return;
        }

        $this->resetValidation();
        unset($this->availableSlots, $this->selectedDateAvailability);

        if (count($this->availableSlots) > 0) {
            $this->newDate = $this->availableSlots[0]['date'];
            $this->newPeriod = $this->availableSlots[0]['period'];
        } else {
            $this->newDate = now()->addDay()->toDateString();
            $this->newPeriod = 'morning';
        }

        $this->showRescheduleModal = true;
    }

    public function selectQuickSlot(string $date, string $period): void
    {
        $this->newDate = $date;
        $this->newPeriod = $period;
        unset($this->selectedDateAvailability);
    }

    public function updatedNewDate(): void
    {
        unset($this->selectedDateAvailability);
    }

    public function updateInquiry(): void
    {
        $this->resetValidation();

        $inquiry = Inquiry::query()->with(['client', 'appointment'])->findOrFail($this->inquiryId);

        if ($this->isLinkExpired) {
            $this->addError('inquiry', __('This management link has expired. Please contact our team directly.'));

            return;
        }

        if (! $inquiry->canEditDetails($inquiry->appointment)) {
            $message = ($inquiry->appointment !== null && $inquiry->appointment->isWithinCutoff())
                ? __(self::CUTOFF_NOTICE)
                : __('This inquiry can no longer be edited in its current status.');

            $this->addError('inquiry', $message);
            $this->flashBanner($message, 'error');

            return;
        }

        $validated = $this->validate([
            'clientPhone' => ['required', 'string', 'max:50'],
            'clientAddress' => ['required', 'string', 'max:500'],
            'jobDescription' => ['required', 'string', 'max:2000'],
            'selectedServices' => ['required', 'array', 'min:1'],
            'selectedServices.*' => ['integer', 'exists:services,id'],
        ], [
            'selectedServices.required' => __('Please select at least one service.'),
            'selectedServices.min' => __('Please select at least one service.'),
        ]);

        DB::transaction(function () use ($inquiry, $validated): void {
            $lockedInquiry = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            $lockedAppointment = $lockedInquiry->appointment()->lockForUpdate()->first();

            if (! $lockedInquiry->canEditDetails($lockedAppointment)) {
                return;
            }

            if ($lockedInquiry->client !== null) {
                $lockedInquiry->client->update([
                    'phone' => $validated['clientPhone'],
                    'address' => $validated['clientAddress'],
                ]);
            }

            $lockedInquiry->update([
                'job_description' => $validated['jobDescription'],
            ]);

            $lockedInquiry->services()->sync($validated['selectedServices']);
        });

        $this->clearCachedState();
        $this->showEditModal = false;
        $this->flashBanner(__('Your inquiry details have been updated.'));
        Flux::toast(variant: 'success', text: __('Your inquiry details have been updated.'));
    }

    public function reschedule(): void
    {
        $this->resetValidation();

        $inquiry = Inquiry::query()->with(['client', 'services', 'appointment'])->findOrFail($this->inquiryId);
        $appointment = $inquiry->appointment;

        if ($this->isLinkExpired) {
            $this->addError('reschedule', __('This management link has expired. Please contact our team directly.'));

            return;
        }

        if (! $inquiry->canRescheduleOrCancel($appointment)) {
            $message = ($appointment !== null && $appointment->isWithinCutoff())
                ? __(self::CUTOFF_NOTICE)
                : __('This appointment can no longer be rescheduled.');

            $this->addError('reschedule', $message);
            $this->flashBanner($message, 'error');

            return;
        }

        $validated = $this->validate([
            'newDate' => ['required', 'date', 'after:today'],
            'newPeriod' => ['required', 'in:morning,afternoon'],
        ]);

        $slot = Appointment::SLOT_TIMES[$validated['newPeriod']];
        $targetDate = CarbonImmutable::parse($validated['newDate'])->toDateString();

        if (
            $appointment !== null
            && $appointment->scheduled_date->toDateString() === $targetDate
            && $appointment->start_time === $slot['start']
        ) {
            $this->addError('reschedule', __('Please choose a different date or time slot from your current booking.'));

            return;
        }

        $outcome = DB::transaction(function () use ($inquiry, $appointment, $targetDate, $slot): string {
            $lockedInquiry = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            $lockedAppointment = $appointment !== null
                ? Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail()
                : $lockedInquiry->appointment()->lockForUpdate()->first();

            if (! $lockedInquiry->canRescheduleOrCancel($lockedAppointment)) {
                return 'locked';
            }

            $availableStaffCount = User::query()->availableStaff()->count();

            $overlapping = Appointment::query()
                ->whereIn('status', Appointment::ACTIVE_STATUSES)
                ->when($lockedAppointment !== null, fn ($query) => $query->where('id', '!=', $lockedAppointment->id))
                ->whereDate('scheduled_date', $targetDate)
                ->where('start_time', '<', $slot['end'])
                ->where('end_time', '>', $slot['start'])
                ->lockForUpdate()
                ->get(['id', 'user_id']);

            $staffConflict = $lockedAppointment?->user_id !== null
                && $overlapping->contains('user_id', $lockedAppointment->user_id);

            $capacityFull = $availableStaffCount === 0 || $overlapping->count() >= $availableStaffCount;

            if ($staffConflict || $capacityFull) {
                return 'taken';
            }

            if ($lockedAppointment !== null) {
                $lockedAppointment->update([
                    'scheduled_date' => $targetDate,
                    'start_time' => $slot['start'],
                    'end_time' => $slot['end'],
                    'reminder_sent_at' => null,
                ]);
            } else {
                Appointment::create([
                    'client_id' => $lockedInquiry->client_id,
                    'inquiry_id' => $lockedInquiry->id,
                    'user_id' => null,
                    'scheduled_date' => $targetDate,
                    'start_time' => $slot['start'],
                    'end_time' => $slot['end'],
                    'status' => 'pending',
                ]);
            }

            return 'ok';
        });

        if ($outcome === 'locked') {
            $this->addError('reschedule', __(self::CUTOFF_NOTICE));
            $this->flashBanner(__(self::CUTOFF_NOTICE), 'error');

            return;
        }

        if ($outcome === 'taken') {
            $this->clearCachedState();
            session()->flash('reschedule_error', __(self::SLOT_TAKEN_NOTICE));
            $this->addError('reschedule', __(self::SLOT_TAKEN_NOTICE));
            Flux::toast(variant: 'danger', text: __(self::SLOT_TAKEN_NOTICE));

            return;
        }

        $this->clearCachedState();
        $this->showRescheduleModal = false;

        $refreshedInquiry = $this->inquiry;
        $refreshedAppointment = $refreshedInquiry->appointment;

        if ($refreshedInquiry->client !== null && $refreshedAppointment !== null) {
            try {
                $refreshedManageUrl = $refreshedInquiry->manageUrl($refreshedAppointment);

                Mail::to($refreshedInquiry->client->email)->send(new BookingUpdateMail(
                    client: $refreshedInquiry->client,
                    inquiry: $refreshedInquiry,
                    appointment: $refreshedAppointment,
                    manageUrl: $refreshedManageUrl,
                ));

                if (app()->isLocal()) {
                    Log::info("Client manage booking link (Inquiry #{$refreshedInquiry->id}): {$refreshedManageUrl}");
                }
            } catch (\Throwable $e) {
                Log::error('Reschedule confirmation email failed: '.$e->getMessage());
            }
        }

        $this->flashBanner(__('Your appointment has been rescheduled. A confirmation email is on its way.'));
        Flux::toast(variant: 'success', text: __('Appointment rescheduled successfully.'));
    }

    public function cancel(): void
    {
        $this->resetValidation();

        $inquiry = Inquiry::query()->with(['appointment'])->findOrFail($this->inquiryId);
        $appointment = $inquiry->appointment;

        if ($this->isLinkExpired) {
            $this->addError('cancel', __('This management link has expired. Please contact our team directly.'));

            return;
        }

        if (! $inquiry->canRescheduleOrCancel($appointment)) {
            $message = ($appointment !== null && $appointment->isWithinCutoff())
                ? __(self::CUTOFF_NOTICE)
                : __('This appointment can no longer be cancelled.');

            $this->addError('cancel', $message);
            $this->flashBanner($message, 'error');

            return;
        }

        $cancelled = DB::transaction(function () use ($inquiry, $appointment): bool {
            $lockedInquiry = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            $lockedAppointment = $appointment !== null
                ? Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail()
                : $lockedInquiry->appointment()->lockForUpdate()->first();

            if (! $lockedInquiry->canRescheduleOrCancel($lockedAppointment)) {
                return false;
            }

            if ($lockedAppointment !== null) {
                $lockedAppointment->update(['status' => 'cancelled']);
            }

            if ($lockedInquiry->status !== 'quoted') {
                $lockedInquiry->update(['status' => 'cancelled']);
            }

            return true;
        });

        if (! $cancelled) {
            $this->addError('cancel', __(self::CUTOFF_NOTICE));
            $this->flashBanner(__(self::CUTOFF_NOTICE), 'error');

            return;
        }

        $this->clearCachedState();
        $this->showCancelModal = false;
        $this->flashBanner(__('Your appointment has been cancelled and the time slot has been released.'));
        Flux::toast(variant: 'success', text: __('Appointment cancelled.'));
    }

    public function statusPillClasses(string $status): string
    {
        return match ($status) {
            'pending' => 'bg-[#FFE000] text-zinc-950',
            'ongoing', 'confirmed' => 'bg-sky-300/90 text-sky-950',
            'quoted' => 'bg-purple-200 text-purple-950',
            'completed' => 'bg-green-300/90 text-green-950',
            'cancelled' => 'bg-red-400 text-white',
            default => 'bg-zinc-200 text-zinc-800',
        };
    }

    protected function syncFormFields(Inquiry $inquiry): void
    {
        $this->clientPhone = (string) ($inquiry->client?->phone ?? '');
        $this->clientAddress = (string) ($inquiry->client?->address ?? '');
        $this->jobDescription = (string) $inquiry->job_description;
        $this->selectedServices = $inquiry->services->pluck('id')->all();
    }

    protected function clearCachedState(): void
    {
        unset(
            $this->inquiry,
            $this->appointment,
            $this->canEditDetails,
            $this->canRescheduleOrCancel,
            $this->canModify,
            $this->isWithin24Hours,
            $this->availableSlots,
            $this->selectedDateAvailability,
        );
    }

    protected function flashBanner(string $message, string $type = 'success'): void
    {
        $this->feedbackMessage = $message;
        $this->feedbackType = $type;
    }
}; ?>

<div>
    {{-- Branded Hero Strip --}}
    <section class="relative overflow-hidden bg-zinc-950 text-white">
        <img
            src="{{ asset('images/hero-construction.jpg') }}"
            alt=""
            class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-45"
        />
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/92 via-black/78 to-black/45"></div>
        <div class="pointer-events-none absolute left-0 top-0 h-20 w-20 -translate-x-10 -translate-y-10 rotate-45 bg-[#FFE000]"></div>

        <div class="relative mx-auto flex max-w-5xl flex-col justify-between gap-4 px-4 py-10 sm:flex-row sm:items-end sm:px-6 lg:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-[#FFE000]">
                    {{ __('Client Self-Service Portal') }}
                </p>
                <h1 class="mt-1.5 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">
                    {{ __('Inquiry #:id & Appointment Details', ['id' => $this->inquiry->id]) }}
                </h1>
                <p class="mt-1 text-sm text-zinc-300">
                    {{ __('Review your project inquiry, reschedule your visit, or update booking details.') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold {{ $this->statusPillClasses($this->inquiry->status) }}">
                    {{ __('Inquiry: :status', ['status' => ucfirst($this->inquiry->status)]) }}
                </span>

                @if ($this->appointment)
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold {{ $this->statusPillClasses($this->appointment->status) }}">
                        {{ __('Appointment: :status', ['status' => ucfirst($this->appointment->status)]) }}
                    </span>
                @endif
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-5xl space-y-6 px-4 py-10 sm:px-6 lg:px-8">
        {{-- Feedback Banner --}}
        @if ($feedbackMessage)
            <div @class([
                'rounded-2xl border px-5 py-4 text-sm font-medium',
                'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-200' => $feedbackType === 'success',
                'border-red-200 bg-red-50 text-red-900 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200' => $feedbackType === 'error',
            ])>
                {{ $feedbackMessage }}
            </div>
        @endif

        {{-- 24-Hour Cutoff / Lock Notice --}}
        @if ($this->isWithin24Hours)
            <div class="flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                <flux:icon.exclamation-triangle class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-[#FFE000]" />
                <div>
                    <p class="font-bold">{{ __('Changes Locked (24-Hour Cutoff)') }}</p>
                    <p class="mt-1 leading-relaxed">{{ $this->cutoffNotice }}</p>
                    <p class="mt-2 text-xs font-medium text-amber-800 dark:text-amber-200">
                        {{ __('Phone:') }} +63 912 345 6789 &bull; {{ __('Email:') }} jgnorabuilders@gmail.com
                    </p>
                </div>
            </div>
        @elseif (! $this->canEditDetails || ! $this->canRescheduleOrCancel)
            <div class="flex items-start gap-3 rounded-2xl border border-zinc-200 bg-white p-5 text-sm text-zinc-700 shadow-xs dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300">
                <flux:icon.information-circle class="mt-0.5 size-5 shrink-0 text-zinc-500" />
                <div>
                    <p class="font-semibold text-zinc-950 dark:text-white">{{ __('Self-Service Modifications Restricted') }}</p>
                    @if ($this->appointment && in_array($this->appointment->status, ['completed', 'cancelled'], true))
                        <p class="mt-1">
                            {{ __('This appointment is marked as :status. Online editing, rescheduling, and cancellation are closed.', ['status' => $this->appointment->status]) }}
                        </p>
                    @elseif ($this->inquiry->status === 'quoted')
                        <p class="mt-1">
                            {{ __('A quotation has already been issued for this inquiry, so project details are locked. You may still reschedule or cancel more than 24 hours before your appointment.') }}
                        </p>
                    @else
                        <p class="mt-1">{{ $this->cutoffNotice }}</p>
                    @endif
                </div>
            </div>
        @endif

        {{-- Action Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div>
                <p class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Manage Your Booking') }}</p>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    @if ($this->appointment)
                        {{ __('Online changes close 24 hours before :datetime.', ['datetime' => $this->appointment->scheduledAt()->format('M j, Y \a\t g:i A')]) }}
                    @else
                        {{ __('Choose an available time slot or update your inquiry details below.') }}
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <button
                    type="button"
                    wire:click="openEditModal"
                    @disabled(! $this->canEditDetails)
                    data-test="edit-inquiry-button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-zinc-300 bg-white px-4 py-2 text-xs font-semibold text-zinc-900 transition hover:border-zinc-950 disabled:cursor-not-allowed disabled:opacity-45 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:hover:border-[#FFE000]"
                >
                    <flux:icon.pencil-square class="size-4" />
                    <span>{{ __('Edit Inquiry') }}</span>
                </button>

                <button
                    type="button"
                    wire:click="openRescheduleModal"
                    @disabled(! $this->canRescheduleOrCancel)
                    data-test="reschedule-button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:cursor-not-allowed disabled:opacity-45"
                >
                    <flux:icon.calendar-days class="size-4" />
                    <span>{{ $this->appointment ? __('Reschedule') : __('Choose Schedule') }}</span>
                </button>

                <button
                    type="button"
                    wire:click="$set('showCancelModal', true)"
                    @disabled(! $this->canRescheduleOrCancel)
                    data-test="cancel-booking-button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-red-600 px-4 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-45"
                >
                    <flux:icon.x-circle class="size-4" />
                    <span>{{ __('Cancel Booking') }}</span>
                </button>
            </div>
        </div>

        {{-- Details Cards --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Appointment Schedule Summary --}}
            <div class="rounded-2xl border border-zinc-200/90 bg-white p-6 shadow-xs lg:col-span-5 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3 border-b border-zinc-100 pb-4 dark:border-zinc-800">
                    <div class="flex size-10 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                        <flux:icon.calendar-days class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-zinc-950 dark:text-white">{{ __('Scheduled Appointment') }}</h2>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Site visit & consultation slot') }}</p>
                    </div>
                </div>

                @if ($this->appointment)
                    <dl class="mt-5 space-y-4 text-sm">
                        <div class="rounded-xl bg-zinc-50 p-3.5 dark:bg-zinc-800/60">
                            <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Date') }}</dt>
                            <dd class="mt-0.5 font-bold text-zinc-950 dark:text-white">
                                {{ $this->appointment->scheduled_date->format('l, F j, Y') }}
                            </dd>
                        </div>

                        <div class="rounded-xl bg-zinc-50 p-3.5 dark:bg-zinc-800/60">
                            <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Time Window') }}</dt>
                            <dd class="mt-0.5 font-bold text-zinc-950 dark:text-white">
                                {{ $this->appointment->formattedTimeRange() }}
                            </dd>
                        </div>

                        <div class="rounded-xl bg-zinc-50 p-3.5 dark:bg-zinc-800/60">
                            <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Assigned Staff') }}</dt>
                            <dd class="mt-0.5 font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $this->appointment->assignedStaff?->name ?? __('To be assigned by JG-Nora Builders') }}
                            </dd>
                        </div>

                        <div class="rounded-xl bg-zinc-50 p-3.5 dark:bg-zinc-800/60">
                            <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Appointment Status') }}</dt>
                            <dd class="mt-1">
                                <span class="inline-flex items-center rounded-full px-3 py-0.5 text-xs font-bold {{ $this->statusPillClasses($this->appointment->status) }}">
                                    {{ ucfirst($this->appointment->status) }}
                                </span>
                            </dd>
                        </div>
                    </dl>
                @else
                    <div class="mt-5 rounded-xl border border-dashed border-zinc-300 p-5 text-center text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">
                        <p>{{ __('No appointment slot is currently scheduled for this inquiry.') }}</p>
                        @if ($this->canRescheduleOrCancel)
                            <button
                                type="button"
                                wire:click="openRescheduleModal"
                                class="mt-3 inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950"
                            >
                                {{ __('Pick an Available Slot') }}
                            </button>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Client & Inquiry Details --}}
            <div class="rounded-2xl border border-zinc-200/90 bg-white p-6 shadow-xs lg:col-span-7 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center gap-3 border-b border-zinc-100 pb-4 dark:border-zinc-800">
                    <div class="flex size-10 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                        <flux:icon.document-text class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-zinc-950 dark:text-white">{{ __('Inquiry Information') }}</h2>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Submitted client & project scope details') }}</p>
                    </div>
                </div>

                <dl class="mt-5 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Client Name') }}</dt>
                        <dd class="mt-0.5 font-semibold text-zinc-950 dark:text-white">{{ $this->inquiry->client?->name ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Email') }}</dt>
                        <dd class="mt-0.5 text-zinc-800 dark:text-zinc-200">{{ $this->inquiry->client?->email ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Phone Number') }}</dt>
                        <dd class="mt-0.5 text-zinc-800 dark:text-zinc-200">{{ $this->inquiry->client?->phone ?? '—' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Address') }}</dt>
                        <dd class="mt-0.5 text-zinc-800 dark:text-zinc-200">{{ $this->inquiry->client?->address ?? '—' }}</dd>
                    </div>
                </dl>

                <div class="mt-5 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Services Requested') }}
                    </p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @forelse ($this->inquiry->services as $service)
                            <span
                                wire:key="requested-service-{{ $service->id }}"
                                class="rounded-full bg-[#FFE000]/30 px-3 py-1 text-xs font-semibold text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]"
                            >
                                {{ $service->service_name }}
                            </span>
                        @empty
                            <span class="text-xs text-zinc-500">—</span>
                        @endforelse
                    </div>

                    <p class="mt-5 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Job Description') }}
                    </p>
                    <p class="mt-2 rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-sm leading-relaxed text-zinc-700 dark:border-zinc-800 dark:bg-zinc-800/60 dark:text-zinc-200">
                        {{ $this->inquiry->job_description }}
                    </p>
                </div>
            </div>
        </div>
    </section>

    {{-- Edit Inquiry Modal --}}
    <flux:modal wire:model="showEditModal" scroll="body" class="w-full max-w-xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">{{ __('Edit Inquiry Details') }}</flux:heading>
                <flux:text class="mt-1 text-sm">{{ __('Update your contact details, requested services, or project description.') }}</flux:text>
            </div>

            @error('inquiry')
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-300">
                    {{ $message }}
                </div>
            @enderror

            <form wire:submit="updateInquiry" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="clientPhone" :label="__('Phone Number*')" type="text" required />
                    <flux:input wire:model="clientAddress" :label="__('Address*')" type="text" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                        {{ __('Services Needed*') }}
                    </label>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach ($this->allServices as $service)
                            <label
                                wire:key="edit-service-{{ $service->id }}"
                                class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-zinc-200 px-3 py-2 text-xs transition hover:border-[#FFE000] dark:border-zinc-700"
                            >
                                <input
                                    type="checkbox"
                                    wire:model="selectedServices"
                                    value="{{ $service->id }}"
                                    class="size-4 rounded border-zinc-300 accent-[#FFE000]"
                                />
                                <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $service->service_name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('selectedServices')
                        <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <flux:textarea
                    wire:model="jobDescription"
                    :label="__('Project / Job Description*')"
                    rows="4"
                    required
                />

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showEditModal', false)">
                        {{ __('Cancel') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Save Changes') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>

    {{-- Reschedule Modal --}}
    <flux:modal wire:model="showRescheduleModal" scroll="body" class="w-full max-w-xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">{{ $this->appointment ? __('Reschedule Appointment') : __('Choose an Appointment Slot') }}</flux:heading>
                <flux:text class="mt-1 text-sm">{{ __('Select an open date and half-day slot. Availability updates in real time.') }}</flux:text>
            </div>

            @if (session('reschedule_error'))
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-300">
                    {{ session('reschedule_error') }}
                </div>
            @endif

            @error('reschedule')
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-300">
                    {{ $message }}
                </div>
            @enderror

            @if (count($this->availableSlots) > 0)
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Upcoming Open Slots') }}
                    </p>
                    <div class="mt-2 grid max-h-44 grid-cols-1 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
                        @foreach (array_slice($this->availableSlots, 0, 8) as $slot)
                            @php($isSelected = $newDate === $slot['date'] && $newPeriod === $slot['period'])
                            <button
                                type="button"
                                wire:key="quick-slot-{{ $slot['date'] }}-{{ $slot['period'] }}"
                                wire:click="selectQuickSlot('{{ $slot['date'] }}', '{{ $slot['period'] }}')"
                                @class([
                                    'cursor-pointer rounded-xl border px-3 py-2 text-left text-xs transition',
                                    'border-[#FFE000] bg-[#FFE000]/20 font-semibold text-zinc-950 dark:text-white' => $isSelected,
                                    'border-zinc-200 hover:border-[#FFE000] dark:border-zinc-700' => ! $isSelected,
                                ])
                            >
                                <span class="block font-bold">{{ $slot['formatted_date'] }}</span>
                                <span class="block text-[11px] text-zinc-600 dark:text-zinc-400">{{ $slot['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            <form wire:submit="reschedule" class="space-y-4 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                <flux:input
                    wire:model.live="newDate"
                    :label="__('Select Date*')"
                    type="date"
                    min="{{ now()->addDay()->format('Y-m-d') }}"
                    required
                />

                <div>
                    <span class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('Select Time Slot*') }}</span>
                    <div class="mt-2 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        @foreach ($this->selectedDateAvailability as $period => $info)
                            <label
                                wire:key="period-{{ $newDate }}-{{ $period }}"
                                @class([
                                    'flex items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-xs transition',
                                    'cursor-pointer border-zinc-200 hover:border-[#FFE000] has-[:checked]:border-[#FFE000] has-[:checked]:bg-[#FFE000]/15 dark:border-zinc-700' => $info['available'] && ! $info['is_current'],
                                    'cursor-not-allowed border-zinc-200 bg-zinc-100 opacity-55 dark:border-zinc-800 dark:bg-zinc-800/50' => ! $info['available'] || $info['is_current'],
                                ])
                            >
                                <input
                                    type="radio"
                                    wire:model="newPeriod"
                                    value="{{ $period }}"
                                    @disabled(! $info['available'] || $info['is_current'])
                                    class="size-4 accent-[#FFE000]"
                                />
                                <span>
                                    <span class="block font-semibold text-zinc-900 dark:text-white">{{ $info['label'] }}</span>
                                    <span class="block text-[11px] text-zinc-500">
                                        @if ($info['is_current'])
                                            {{ __('Current booking') }}
                                        @elseif (! $info['available'])
                                            {{ __('Unavailable / Fully booked') }}
                                        @else
                                            {{ __('Available') }}
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showRescheduleModal', false)">
                        {{ __('Close') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Confirm New Schedule') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>

    {{-- Cancel Confirmation Modal --}}
    <flux:modal wire:model="showCancelModal" scroll="body" class="w-full max-w-md p-6">
        <div class="space-y-4">
            <div class="pr-8">
                <flux:heading size="lg">{{ __('Cancel This Booking?') }}</flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Cancelling will immediately release your scheduled appointment slot so other clients can book it. This action cannot be undone online.') }}
                </flux:text>
            </div>

            @error('cancel')
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-300">
                    {{ $message }}
                </div>
            @enderror

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showCancelModal', false)">
                    {{ __('Keep Booking') }}
                </flux:button>
                <flux:button type="button" variant="danger" wire:click="cancel" wire:loading.attr="disabled">
                    {{ __('Yes, Cancel Booking') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
