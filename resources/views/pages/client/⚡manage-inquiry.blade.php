<?php

use App\Models\Appointment;
use App\Models\Inquiry;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AppointmentAvailabilityService;
use App\Services\BookingNotificationService;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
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

    public ?int $activeAppointmentId = null;

    public string $slotModalMode = 'reschedule';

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

        $inquiry->load(['client', 'services', 'appointments.services', 'appointments.assignedStaff']);
        $this->syncFormFields($inquiry);

        $defaultAppointment = $this->resolveDefaultAppointment($inquiry->appointments);
        $this->activeAppointmentId = $defaultAppointment?->id;

        $this->newDate = now()->addDay()->toDateString();
    }

    #[Computed]
    public function inquiry(): Inquiry
    {
        return Inquiry::query()
            ->with([
                'client',
                'services',
                'appointments' => fn ($query) => $query
                    ->with(['services', 'assignedStaff'])
                    ->orderByRaw('CASE WHEN scheduled_date IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('scheduled_date')
                    ->orderBy('start_time')
                    ->orderBy('id'),
            ])
            ->findOrFail($this->inquiryId);
    }

    #[Computed]
    public function appointment(): ?Appointment
    {
        return $this->activeAppointment;
    }

    #[Computed]
    public function activeAppointment(): ?Appointment
    {
        $appointments = $this->inquiry->appointments;

        if ($this->activeAppointmentId !== null) {
            $matched = $appointments->firstWhere('id', $this->activeAppointmentId);

            if ($matched !== null) {
                return $matched;
            }
        }

        return $this->resolveDefaultAppointment($appointments);
    }

    /**
     * Map appointment_id => bool indicating whether at least one active staff holds every service on that card.
     *
     * @return array<int, bool>
     */
    #[Computed]
    public function qualifiedStaffMap(): array
    {
        $appointments = $this->inquiry->appointments;

        if ($appointments->isEmpty()) {
            return [];
        }

        $activeStaffSkills = User::query()
            ->availableStaff()
            ->with('services:id')
            ->get(['id'])
            ->map(fn (User $staff): array => $staff->services
                ->pluck('id')
                ->map(fn (int|string $id): int => (int) $id)
                ->all())
            ->all();

        $map = [];

        foreach ($appointments as $appointment) {
            $requiredServiceIds = $this->serviceIdsForCard($appointment);

            if ($requiredServiceIds === []) {
                $map[$appointment->id] = User::query()->availableStaff()->exists();

                continue;
            }

            $hasMatch = false;

            foreach ($activeStaffSkills as $skillIds) {
                if (array_diff($requiredServiceIds, $skillIds) === []) {
                    $hasMatch = true;

                    break;
                }
            }

            $map[$appointment->id] = $hasMatch;
        }

        return $map;
    }

    #[Computed]
    public function isLinkExpired(): bool
    {
        return $this->expiresAt !== null && now()->timestamp > $this->expiresAt;
    }

    #[Computed]
    public function isWithin24Hours(): bool
    {
        $target = $this->activeAppointment;

        if ($target !== null) {
            return $target->status !== 'unassigned'
                && ! in_array($target->status, ['quoted', 'completed', 'cancelled'], true)
                && $target->isWithinCutoff();
        }

        return $this->inquiry->appointments->contains(
            fn (Appointment $item): bool => $item->status !== 'unassigned'
                && ! in_array($item->status, ['quoted', 'completed', 'cancelled'], true)
                && $item->isWithinCutoff()
        );
    }

    #[Computed]
    public function hasQuotedAppointment(): bool
    {
        return $this->inquiry->hasQuotedAppointment();
    }

    #[Computed]
    public function canEditDetails(): bool
    {
        if ($this->isLinkExpired) {
            return false;
        }

        return $this->inquiry->canEditDetails($this->activeAppointment);
    }

    #[Computed]
    public function canRescheduleOrCancel(): bool
    {
        if ($this->isLinkExpired) {
            return false;
        }

        $target = $this->activeAppointment;

        if ($target !== null) {
            return $this->inquiry->canRescheduleOrCancel($target);
        }

        return $this->inquiry->canRescheduleOrCancel();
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
     * Compute real-time open slots for the active card (unassigned or scheduled) respecting qualified staff and city window limits.
     *
     * @return list<array{date: string, formatted_date: string, period: string, label: string, slot_type?: string}>
     */
    #[Computed]
    public function availableSlots(): array
    {
        $appointment = $this->activeAppointment;
        $availabilityService = app(AppointmentAvailabilityService::class);
        $city = (string) ($this->inquiry->city ?? '');
        $vehicleCapacity = SystemSetting::vehicleCapacity();

        if ($appointment !== null && $appointment->status === 'unassigned') {
            $serviceIds = $this->serviceIdsForCard($appointment);

            if ($serviceIds === []) {
                return [];
            }

            if (count($serviceIds) === 1) {
                return $availabilityService->getOpenSlotsForService($serviceIds[0], $city, 14, $this->inquiry->id);
            }

            return $availabilityService->getSingleAppointmentSuggestions($serviceIds, $city, 28, 14, $this->inquiry->id);
        }

        // Scheduled card with attached appointment services: enforce qualified skills + city proximity + vehicle capacity limits.
        if ($appointment !== null && $appointment->services->isNotEmpty()) {
            $serviceIds = $appointment->services
                ->pluck('id')
                ->map(fn (int|string $id): int => (int) $id)
                ->values()
                ->all();

            $qualifiedStaffIds = User::query()
                ->availableStaff()
                ->whereHas(
                    'services',
                    fn (Builder $query) => $query->whereIn('services.id', $serviceIds),
                    '=',
                    count($serviceIds),
                )
                ->orderBy('id')
                ->pluck('id')
                ->map(fn (int|string $id): int => (int) $id)
                ->all();

            if ($qualifiedStaffIds === []) {
                return [];
            }

            $startDay = CarbonImmutable::now()->addDay()->startOfDay();
            $endDay = $startDay->addDays(13);

            $activeAppointments = Appointment::query()
                ->leftJoin('inquiries', 'appointments.inquiry_id', '=', 'inquiries.id')
                ->whereIn('appointments.status', Appointment::ACTIVE_STATUSES)
                ->where('appointments.id', '!=', $appointment->id)
                ->whereNotNull('appointments.scheduled_date')
                ->whereDate('appointments.scheduled_date', '>=', $startDay->toDateString())
                ->whereDate('appointments.scheduled_date', '<=', $endDay->toDateString())
                ->get([
                    'appointments.id',
                    'appointments.inquiry_id',
                    'appointments.user_id',
                    'appointments.scheduled_date',
                    'appointments.start_time',
                    'appointments.end_time',
                    'inquiries.city as inquiry_city',
                ]);

            $windowMap = $availabilityService->indexWindowCities($activeAppointments);
            $windowTrips = $availabilityService->indexWindowTrips($activeAppointments);
            $normalizedCity = $availabilityService->normalizeCity($city);
            $slots = [];
            $day = $startDay;

            while ($day->lte($endDay)) {
                if (! $day->isSunday()) {
                    $dateStr = $day->toDateString();

                    foreach (Appointment::SLOT_TIMES as $period => $times) {
                        $isCurrentSlot = $appointment->scheduled_date?->toDateString() === $dateStr
                            && $appointment->start_time === $times['start'];

                        if ($isCurrentSlot) {
                            continue;
                        }

                        $existingTrips = $windowTrips[$dateStr][$period] ?? [];
                        $openStaffExists = false;

                        foreach ($qualifiedStaffIds as $staffId) {
                            $existingCities = $windowMap[$staffId][$dateStr][$period] ?? [];

                            if (
                                $availabilityService->evaluateWindowState($existingCities, $normalizedCity) !== null
                                && $availabilityService->canFitVehicleCapacity($existingTrips, $staffId, $this->inquiry->id, $vehicleCapacity)
                            ) {
                                $openStaffExists = true;

                                break;
                            }
                        }

                        if ($openStaffExists) {
                            $slots[] = [
                                'date' => $dateStr,
                                'formatted_date' => $day->format('D, M j, Y'),
                                'period' => $period,
                                'label' => $times['label'],
                            ];
                        }
                    }
                }

                $day = $day->addDay();
            }

            return $slots;
        }

        // Legacy fallback when appointment has no appointment_service pivot rows attached.
        $availableStaffCount = User::query()->availableStaff()->count();

        if ($availableStaffCount === 0) {
            return [];
        }

        $startDay = CarbonImmutable::now()->addDay()->startOfDay();
        $endDay = $startDay->addDays(13);

        $activeAppointments = Appointment::query()
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->whereNotNull('scheduled_date')
            ->when($appointment !== null, fn ($query) => $query->where('id', '!=', $appointment->id))
            ->whereDate('scheduled_date', '>=', $startDay->toDateString())
            ->whereDate('scheduled_date', '<=', $endDay->toDateString())
            ->get(['id', 'inquiry_id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);

        $windowTrips = $availabilityService->indexWindowTrips($activeAppointments);
        $slots = [];
        $day = $startDay;

        while ($day->lte($endDay)) {
            if (! $day->isSunday()) {
                $dateStr = $day->toDateString();

                foreach (Appointment::SLOT_TIMES as $period => $times) {
                    $isCurrentSlot = $appointment !== null
                        && $appointment->scheduled_date?->toDateString() === $dateStr
                        && $appointment->start_time === $times['start'];

                    if ($isCurrentSlot) {
                        continue;
                    }

                    $overlapping = $activeAppointments->filter(
                        fn (Appointment $other): bool => $other->scheduled_date?->toDateString() === $dateStr
                            && $other->start_time < $times['end']
                            && $other->end_time > $times['start']
                    );

                    $staffTaken = $appointment?->user_id !== null
                        && $overlapping->contains('user_id', $appointment->user_id);

                    $vehicleFits = $availabilityService->canFitVehicleCapacity(
                        $windowTrips[$dateStr][$period] ?? [],
                        $appointment?->user_id,
                        $this->inquiry->id,
                        $vehicleCapacity,
                    );

                    if ($staffTaken || $overlapping->count() >= $availableStaffCount || ! $vehicleFits) {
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
     * Real-time period availability for the currently picked date in the slot modal.
     *
     * @return array<string, array{label: string, available: bool, is_current: bool}>
     */
    #[Computed]
    public function selectedDateAvailability(): array
    {
        if ($this->newDate === '') {
            return [];
        }

        try {
            $parsedDate = CarbonImmutable::parse($this->newDate);
        } catch (Throwable) {
            return [];
        }

        $appointment = $this->activeAppointment;

        if ($parsedDate->isSunday()) {
            $closed = [];

            foreach (Appointment::SLOT_TIMES as $period => $times) {
                $closed[$period] = [
                    'label' => $times['label'],
                    'available' => false,
                    'is_current' => false,
                ];
            }

            return $closed;
        }

        $availabilityService = app(AppointmentAvailabilityService::class);
        $city = (string) ($this->inquiry->city ?? '');
        $normalizedCity = $availabilityService->normalizeCity($city);
        $vehicleCapacity = SystemSetting::vehicleCapacity();

        if ($appointment !== null && ($appointment->status === 'unassigned' || $appointment->services->isNotEmpty())) {
            $serviceIds = $this->serviceIdsForCard($appointment);
            $qualifiedStaffIds = $serviceIds === []
                ? []
                : User::query()
                    ->availableStaff()
                    ->whereHas(
                        'services',
                        fn (Builder $query) => $query->whereIn('services.id', $serviceIds),
                        '=',
                        count($serviceIds),
                    )
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn (int|string $id): int => (int) $id)
                    ->all();

            $activeOnDate = Appointment::query()
                ->leftJoin('inquiries', 'appointments.inquiry_id', '=', 'inquiries.id')
                ->whereIn('appointments.status', Appointment::ACTIVE_STATUSES)
                ->where('appointments.id', '!=', $appointment->id)
                ->whereNotNull('appointments.scheduled_date')
                ->whereDate('appointments.scheduled_date', $this->newDate)
                ->get([
                    'appointments.id',
                    'appointments.inquiry_id',
                    'appointments.user_id',
                    'appointments.scheduled_date',
                    'appointments.start_time',
                    'appointments.end_time',
                    'inquiries.city as inquiry_city',
                ]);

            $windowMap = $availabilityService->indexWindowCities($activeOnDate);
            $windowTrips = $availabilityService->indexWindowTrips($activeOnDate);

            $result = [];

            foreach (Appointment::SLOT_TIMES as $period => $times) {
                $isCurrent = $appointment->status !== 'unassigned'
                    && $appointment->scheduled_date?->toDateString() === $this->newDate
                    && $appointment->start_time === $times['start'];

                $existingTrips = $windowTrips[$this->newDate][$period] ?? [];
                $hasOpenQualified = false;

                foreach ($qualifiedStaffIds as $staffId) {
                    $existingCities = $windowMap[$staffId][$this->newDate][$period] ?? [];

                    if (
                        $availabilityService->evaluateWindowState($existingCities, $normalizedCity) !== null
                        && $availabilityService->canFitVehicleCapacity($existingTrips, $staffId, $this->inquiry->id, $vehicleCapacity)
                    ) {
                        $hasOpenQualified = true;

                        break;
                    }
                }

                $result[$period] = [
                    'label' => $times['label'],
                    'available' => $hasOpenQualified,
                    'is_current' => $isCurrent,
                ];
            }

            return $result;
        }

        // Legacy fallback without skill attachments
        $availableStaffCount = User::query()->availableStaff()->count();

        $activeAppointments = Appointment::query()
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->when($appointment !== null, fn ($query) => $query->where('id', '!=', $appointment->id))
            ->whereDate('scheduled_date', $this->newDate)
            ->get(['id', 'inquiry_id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);

        $windowTrips = $availabilityService->indexWindowTrips($activeAppointments);
        $result = [];

        foreach (Appointment::SLOT_TIMES as $period => $times) {
            $isCurrent = $appointment !== null
                && $appointment->scheduled_date?->toDateString() === $this->newDate
                && $appointment->start_time === $times['start'];

            $overlapping = $activeAppointments->filter(
                fn (Appointment $other): bool => $other->start_time < $times['end']
                    && $other->end_time > $times['start']
            );

            $staffTaken = $appointment?->user_id !== null
                && $overlapping->contains('user_id', $appointment->user_id);

            $vehicleFits = $availabilityService->canFitVehicleCapacity(
                $windowTrips[$this->newDate][$period] ?? [],
                $appointment?->user_id,
                $this->inquiry->id,
                $vehicleCapacity,
            );

            $result[$period] = [
                'label' => $times['label'],
                'available' => $availableStaffCount > 0 && ! $staffTaken && $overlapping->count() < $availableStaffCount && $vehicleFits,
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

    public function openRescheduleModal(?int $appointmentId = null): void
    {
        if ($appointmentId !== null) {
            $this->activeAppointmentId = $appointmentId;
            $this->clearCachedState();
        }

        $target = $this->activeAppointment;

        if ($target !== null && $target->status === 'unassigned') {
            $this->openChooseDateModal($target->id);

            return;
        }

        if (! $this->canRescheduleOrCancel) {
            return;
        }

        $this->slotModalMode = 'reschedule';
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

    public function openChooseDateModal(int $appointmentId): void
    {
        $this->activeAppointmentId = $appointmentId;
        $this->clearCachedState();

        $target = $this->activeAppointment;

        if ($this->isLinkExpired || $target === null || $target->status !== 'unassigned') {
            return;
        }

        if (! ($this->qualifiedStaffMap[$target->id] ?? false)) {
            return;
        }

        $this->slotModalMode = 'choose_date';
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

    public function openCancelModal(?int $appointmentId = null): void
    {
        if ($appointmentId !== null) {
            $this->activeAppointmentId = $appointmentId;
            $this->clearCachedState();
        }

        if (! $this->canRescheduleOrCancel) {
            return;
        }

        $this->resetValidation();
        $this->showCancelModal = true;
    }

    public function selectQuickSlot(string $date, string $period): void
    {
        $this->newDate = $date;
        $this->newPeriod = $period;
        $this->resetErrorBag('newDate');
        unset($this->selectedDateAvailability);
    }

    public function updatedNewDate(): void
    {
        unset($this->selectedDateAvailability);
        $this->resetErrorBag('newDate');

        if (trim($this->newDate) !== '') {
            try {
                if (CarbonImmutable::parse($this->newDate)->isSunday()) {
                    $this->addError('newDate', __('We are closed on Sundays. Please select a date from Monday to Saturday.'));
                }
            } catch (Throwable) {
                // Handled by date validation on submit.
            }
        }
    }

    public function updateInquiry(): void
    {
        $this->resetValidation();

        $inquiry = Inquiry::query()->with(['client', 'appointments'])->findOrFail($this->inquiryId);

        if ($this->isLinkExpired) {
            $this->addError('inquiry', __('This management link has expired. Please contact our team directly.'));

            return;
        }

        $primaryAppointment = $this->activeAppointment ?? $inquiry->appointment;

        if (! $inquiry->canEditDetails($primaryAppointment)) {
            $message = ($primaryAppointment !== null && $primaryAppointment->isWithinCutoff())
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
        ]);

        DB::transaction(function () use ($inquiry, $validated, $primaryAppointment): void {
            $lockedInquiry = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            $lockedAppointment = $primaryAppointment !== null
                ? Appointment::query()->whereKey($primaryAppointment->id)->lockForUpdate()->first()
                : $lockedInquiry->appointment()->lockForUpdate()->first();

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
        });

        $this->clearCachedState();
        $this->showEditModal = false;
        $this->flashBanner(__('Your inquiry details have been updated.'));
        Flux::toast(variant: 'success', text: __('Your inquiry details have been updated.'));
    }

    public function confirmUnassignedDate(): void
    {
        $this->reschedule();
    }

    public function reschedule(): void
    {
        $this->resetValidation();

        $inquiry = Inquiry::query()
            ->with(['client', 'services', 'appointments.services', 'appointments.assignedStaff'])
            ->findOrFail($this->inquiryId);

        $appointment = $this->activeAppointmentId !== null
            ? $inquiry->appointments->firstWhere('id', $this->activeAppointmentId)
            : $this->resolveDefaultAppointment($inquiry->appointments);

        if ($this->isLinkExpired) {
            $this->addError('reschedule', __('This management link has expired. Please contact our team directly.'));

            return;
        }

        if ($appointment !== null && ! $inquiry->canRescheduleOrCancel($appointment)) {
            $message = $appointment->isWithinCutoff()
                ? __(self::CUTOFF_NOTICE)
                : __('This appointment can no longer be rescheduled.');

            $this->addError('reschedule', $message);
            $this->flashBanner($message, 'error');

            return;
        }

        if ($appointment === null && ! $inquiry->canRescheduleOrCancel()) {
            $this->addError('reschedule', __('This appointment can no longer be rescheduled.'));
            $this->flashBanner(__('This appointment can no longer be rescheduled.'), 'error');

            return;
        }

        $notSunday = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            try {
                if (CarbonImmutable::parse($value)->isSunday()) {
                    $fail(__('We are closed on Sundays. Please select a date from Monday to Saturday.'));
                }
            } catch (Throwable) {
                // Handled by the date validation rule.
            }
        };

        $validated = $this->validate([
            'newDate' => ['required', 'date', 'after:today', $notSunday],
            'newPeriod' => ['required', 'in:morning,afternoon'],
        ]);

        $slot = Appointment::SLOT_TIMES[$validated['newPeriod']];
        $targetDate = CarbonImmutable::parse($validated['newDate'])->toDateString();

        if (
            $appointment !== null
            && $appointment->status !== 'unassigned'
            && $appointment->scheduled_date?->toDateString() === $targetDate
            && $appointment->start_time === $slot['start']
        ) {
            $this->addError('reschedule', __('Please choose a different date or time slot from your current booking.'));

            return;
        }

        $previousStaff = $appointment?->assignedStaff;
        $wasUnassigned = $appointment?->status === 'unassigned';
        $availabilityService = app(AppointmentAvailabilityService::class);
        $city = (string) ($inquiry->city ?? '');
        $normalizedCity = $availabilityService->normalizeCity($city);

        [$outcome, $updatedAppointmentId] = DB::transaction(function () use (
            $inquiry,
            $appointment,
            $targetDate,
            $validated,
            $slot,
            $availabilityService,
            $normalizedCity,
        ): array {
            $lockedInquiry = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            $lockedAppointment = $appointment !== null
                ? Appointment::query()->with('services')->whereKey($appointment->id)->lockForUpdate()->firstOrFail()
                : $lockedInquiry->appointment()->with('services')->lockForUpdate()->first();

            if (! $lockedInquiry->canRescheduleOrCancel($lockedAppointment)) {
                return ['locked', null];
            }

            $usesSkillMatching = $lockedAppointment !== null
                && ($lockedAppointment->status === 'unassigned' || $lockedAppointment->services->isNotEmpty());

            if ($usesSkillMatching) {
                $serviceIds = $this->serviceIdsForCard($lockedAppointment, $lockedInquiry);

                if ($serviceIds === []) {
                    return ['no_staff', null];
                }

                $qualifiedStaffIds = User::query()
                    ->availableStaff()
                    ->whereHas(
                        'services',
                        fn (Builder $query) => $query->whereIn('services.id', $serviceIds),
                        '=',
                        count($serviceIds),
                    )
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn (int|string $id): int => (int) $id)
                    ->all();

                if ($qualifiedStaffIds === []) {
                    return ['no_staff', null];
                }

                $vehicleCapacity = SystemSetting::vehicleCapacity();

                $overlapping = Appointment::query()
                    ->leftJoin('inquiries', 'appointments.inquiry_id', '=', 'inquiries.id')
                    ->whereIn('appointments.status', Appointment::ACTIVE_STATUSES)
                    ->where('appointments.id', '!=', $lockedAppointment->id)
                    ->whereNotNull('appointments.scheduled_date')
                    ->whereDate('appointments.scheduled_date', $targetDate)
                    ->where('appointments.start_time', '<', $slot['end'])
                    ->where('appointments.end_time', '>', $slot['start'])
                    ->lockForUpdate()
                    ->get([
                        'appointments.id',
                        'appointments.inquiry_id',
                        'appointments.user_id',
                        'appointments.scheduled_date',
                        'appointments.start_time',
                        'appointments.end_time',
                        'inquiries.city as inquiry_city',
                    ]);

                $windowMap = $availabilityService->indexWindowCities($overlapping);
                $windowTrips = $availabilityService->indexWindowTrips($overlapping);
                $existingTrips = $windowTrips[$targetDate][$validated['newPeriod']] ?? [];
                $chosenStaffId = null;

                // Keep currently assigned staff if still eligible & free/pairable; otherwise pick best open specialist ('free' before 'same_city_pair').
                $candidateOrder = $qualifiedStaffIds;

                if ($lockedAppointment->user_id !== null && in_array($lockedAppointment->user_id, $qualifiedStaffIds, true)) {
                    $candidateOrder = array_values(array_unique(array_merge([$lockedAppointment->user_id], $qualifiedStaffIds)));
                }

                $fallbackPairStaffId = null;

                foreach ($candidateOrder as $staffId) {
                    $existingCities = $windowMap[$staffId][$targetDate][$validated['newPeriod']] ?? [];
                    $state = $availabilityService->evaluateWindowState($existingCities, $normalizedCity);

                    if ($state === null) {
                        continue;
                    }

                    if (! $availabilityService->canFitVehicleCapacity($existingTrips, $staffId, $lockedInquiry->id, $vehicleCapacity)) {
                        continue;
                    }

                    if ($state === 'free') {
                        $chosenStaffId = $staffId;

                        break;
                    }

                    if ($state === 'same_city_pair' && $fallbackPairStaffId === null) {
                        $fallbackPairStaffId = $staffId;
                    }
                }

                $chosenStaffId ??= $fallbackPairStaffId;

                if ($chosenStaffId === null) {
                    return ['taken', null];
                }

                $lockedAppointment->update([
                    'user_id' => $chosenStaffId,
                    'scheduled_date' => $targetDate,
                    'start_time' => $slot['start'],
                    'end_time' => $slot['end'],
                    'status' => $lockedAppointment->status === 'unassigned' ? 'pending' : $lockedAppointment->status,
                    'reminder_sent_at' => null,
                ]);

                $lockedInquiry->syncStatusFromAppointments();

                return ['ok', $lockedAppointment->id];
            }

            // Legacy path for single-appointment records without appointment_service rows
            $availableStaffCount = User::query()->availableStaff()->count();
            $vehicleCapacity = SystemSetting::vehicleCapacity();

            $overlapping = Appointment::query()
                ->whereIn('status', Appointment::ACTIVE_STATUSES)
                ->when($lockedAppointment !== null, fn ($query) => $query->where('id', '!=', $lockedAppointment->id))
                ->whereDate('scheduled_date', $targetDate)
                ->where('start_time', '<', $slot['end'])
                ->where('end_time', '>', $slot['start'])
                ->lockForUpdate()
                ->get(['id', 'inquiry_id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);

            $staffConflict = $lockedAppointment?->user_id !== null
                && $overlapping->contains('user_id', $lockedAppointment->user_id);

            $capacityFull = $availableStaffCount === 0 || $overlapping->count() >= $availableStaffCount;
            $windowTrips = $availabilityService->indexWindowTrips($overlapping);
            $vehicleFits = $availabilityService->canFitVehicleCapacity(
                $windowTrips[$targetDate][$validated['newPeriod']] ?? [],
                $lockedAppointment?->user_id,
                $lockedInquiry->id,
                $vehicleCapacity,
            );

            if ($staffConflict || $capacityFull || ! $vehicleFits) {
                return ['taken', null];
            }

            if ($lockedAppointment !== null) {
                $lockedAppointment->update([
                    'scheduled_date' => $targetDate,
                    'start_time' => $slot['start'],
                    'end_time' => $slot['end'],
                    'reminder_sent_at' => null,
                ]);

                return ['ok', $lockedAppointment->id];
            }

            $created = Appointment::create([
                'client_id' => $lockedInquiry->client_id,
                'inquiry_id' => $lockedInquiry->id,
                'user_id' => null,
                'scheduled_date' => $targetDate,
                'start_time' => $slot['start'],
                'end_time' => $slot['end'],
                'status' => 'pending',
            ]);

            $lockedInquiry->syncStatusFromAppointments();

            return ['ok', $created->id];
        });

        if ($outcome === 'locked') {
            $this->addError('reschedule', __(self::CUTOFF_NOTICE));
            $this->flashBanner(__(self::CUTOFF_NOTICE), 'error');

            return;
        }

        if ($outcome === 'no_staff') {
            $message = __('Our team is currently arranging a specialist for this service. Please check back once dates open.');
            $this->addError('reschedule', $message);
            $this->flashBanner($message, 'error');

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

        $refreshedAppointment = $updatedAppointmentId !== null
            ? Appointment::query()->with(['client', 'inquiry.services', 'services', 'assignedStaff'])->find($updatedAppointmentId)
            : null;

        if ($refreshedAppointment !== null) {
            $notificationService = app(BookingNotificationService::class);

            if ($wasUnassigned) {
                $notificationService->notifyClientPickedDate($refreshedAppointment);
            } else {
                $notificationService->notifyClientRescheduled($refreshedAppointment, $previousStaff);
            }
        }

        $message = $wasUnassigned
            ? __('Your visit date has been scheduled. A confirmation email is on its way.')
            : __('Your appointment has been rescheduled. A confirmation email is on its way.');

        $this->flashBanner($message);
        Flux::toast(variant: 'success', text: $message);
    }

    public function cancel(BookingNotificationService $notificationService): void
    {
        $this->resetValidation();

        $inquiry = Inquiry::query()
            ->with(['client', 'services', 'appointments.services', 'appointments.assignedStaff'])
            ->findOrFail($this->inquiryId);

        $appointment = $this->activeAppointmentId !== null
            ? $inquiry->appointments->firstWhere('id', $this->activeAppointmentId)
            : $this->resolveDefaultAppointment($inquiry->appointments);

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

        $previousStaff = $appointment?->assignedStaff;

        $cancelledId = DB::transaction(function () use ($inquiry, $appointment): ?int {
            $lockedInquiry = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
            $lockedAppointment = $appointment !== null
                ? Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail()
                : $lockedInquiry->appointment()->lockForUpdate()->first();

            if (! $lockedInquiry->canRescheduleOrCancel($lockedAppointment)) {
                return null;
            }

            if ($lockedAppointment !== null) {
                $lockedAppointment->update(['status' => 'cancelled']);
            }

            $lockedInquiry->syncStatusFromAppointments();

            return $lockedAppointment?->id ?? -1;
        });

        if ($cancelledId === null) {
            $this->addError('cancel', __(self::CUTOFF_NOTICE));
            $this->flashBanner(__(self::CUTOFF_NOTICE), 'error');

            return;
        }

        if ($cancelledId > 0) {
            $cancelledAppointment = Appointment::query()
                ->with(['client', 'inquiry.services', 'services', 'assignedStaff'])
                ->find($cancelledId);

            if ($cancelledAppointment !== null) {
                $notificationService->notifyClientCancelled($cancelledAppointment, $previousStaff);
            }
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
            'unassigned' => 'bg-orange-100 text-orange-800 dark:bg-orange-950/60 dark:text-orange-300',
            'ongoing', 'confirmed' => 'bg-sky-300/90 text-sky-950',
            'quoted' => 'bg-purple-200 text-purple-950',
            'completed' => 'bg-green-300/90 text-green-950',
            'cancelled' => 'bg-red-400 text-white',
            default => 'bg-zinc-200 text-zinc-800',
        };
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     */
    protected function resolveDefaultAppointment(Collection $appointments): ?Appointment
    {
        return $appointments->first(
            fn (Appointment $item): bool => ! in_array($item->status, ['cancelled', 'completed', 'quoted'], true)
        ) ?? $appointments->first();
    }

    /**
     * @return list<int>
     */
    protected function serviceIdsForCard(Appointment $appointment, ?Inquiry $inquiry = null): array
    {
        $source = $appointment->services->isNotEmpty()
            ? $appointment->services
            : ($inquiry?->services ?? $this->inquiry->services);

        return $source->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function syncFormFields(Inquiry $inquiry): void
    {
        $this->clientPhone = (string) ($inquiry->client?->phone ?? '');
        $this->clientAddress = (string) ($inquiry->client?->address ?? '');
        $this->jobDescription = (string) $inquiry->job_description;
    }

    protected function clearCachedState(): void
    {
        unset(
            $this->inquiry,
            $this->appointment,
            $this->activeAppointment,
            $this->qualifiedStaffMap,
            $this->canEditDetails,
            $this->canRescheduleOrCancel,
            $this->canModify,
            $this->isWithin24Hours,
            $this->hasQuotedAppointment,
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
                    {{ __('Review your project inquiry, pick available dates, or reschedule/cancel each scheduled visit.') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold {{ $this->statusPillClasses($this->inquiry->status) }}">
                    {{ __('Inquiry: :status', ['status' => ucfirst($this->inquiry->status)]) }}
                </span>

                @if ($this->inquiry->appointments->isNotEmpty())
                    <span class="inline-flex items-center rounded-full bg-white/15 px-3 py-1 text-xs font-bold text-white">
                        {{ trans_choice(':count Visit|:count Visits', $this->inquiry->appointments->count(), ['count' => $this->inquiry->appointments->count()]) }}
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

        {{-- 24-Hour Cutoff Notice (for any visit within 24 hours) --}}
        @if ($this->isWithin24Hours)
            <div class="flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                <flux:icon.exclamation-triangle class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-[#FFE000]" />
                <div>
                    <p class="font-bold">{{ __('Changes Locked (24-Hour Cutoff)') }}</p>
                    <p class="mt-1 leading-relaxed">{{ $this->cutoffNotice }}</p>
                    <p class="mt-2 text-xs font-medium text-amber-800 dark:text-amber-200">
                        {{ __('Phone:') }} +63 912 345 6789 &bull; {{ __('Email:') }} jdnorabuilder@gmail.com
                    </p>
                </div>
            </div>
        @elseif ($this->hasQuotedAppointment)
            <div class="flex items-start gap-3 rounded-2xl border border-zinc-200 bg-white p-5 text-sm text-zinc-700 shadow-xs dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300">
                <flux:icon.information-circle class="mt-0.5 size-5 shrink-0 text-zinc-500" />
                <div>
                    <p class="font-semibold text-zinc-950 dark:text-white">{{ __('Project Details Locked After Quotation') }}</p>
                    <p class="mt-1">
                        {{ __('A quotation has already been issued for this inquiry, so project details and quoted visits are locked.') }}
                    </p>
                </div>
            </div>
        @endif

        {{-- State-Aware Appointment Cards --}}
        <div class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-lg font-extrabold text-zinc-950 dark:text-white">{{ __('Your Visits & Service Schedules') }}</h2>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Each scheduled visit has an independent 24-hour modification cutoff.') }}
                    </p>
                </div>

                <button
                    type="button"
                    wire:click="openEditModal"
                    @disabled(! $this->canEditDetails)
                    data-test="edit-inquiry-button"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-zinc-300 bg-white px-4 py-2 text-xs font-semibold text-zinc-900 transition hover:border-zinc-950 disabled:cursor-not-allowed disabled:opacity-45 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:hover:border-[#FFE000]"
                >
                    <flux:icon.pencil-square class="size-4" />
                    <span>{{ __('Edit Inquiry Details') }}</span>
                </button>
            </div>

            @if ($this->inquiry->appointments->isNotEmpty())
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    @foreach ($this->inquiry->appointments as $cardAppointment)
                        @php($cardServices = $cardAppointment->services->isNotEmpty() ? $cardAppointment->services : $this->inquiry->services)
                        @php($isUnassignedCard = $cardAppointment->status === 'unassigned')
                        @php($isWithinCutoff = ! $isUnassignedCard && $cardAppointment->isWithinCutoff())
                        @php($canModifyCard = ! $this->isLinkExpired && $cardAppointment->canModify())
                        @php($hasQualifiedStaff = $this->qualifiedStaffMap[$cardAppointment->id] ?? false)

                        <div
                            wire:key="appointment-card-{{ $cardAppointment->id }}"
                            data-test="appointment-card-{{ $cardAppointment->id }}"
                            @class([
                                'flex flex-col justify-between rounded-2xl border p-5 shadow-xs',
                                'border-orange-300 bg-orange-50/40 dark:border-orange-900/60 dark:bg-orange-950/20' => $isUnassignedCard,
                                'border-zinc-200/90 bg-white dark:border-zinc-800 dark:bg-zinc-900' => ! $isUnassignedCard,
                            ])
                        >
                            <div class="space-y-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex flex-wrap gap-1.5">
                                        @forelse ($cardServices as $service)
                                            <span
                                                wire:key="card-{{ $cardAppointment->id }}-service-{{ $service->id }}"
                                                class="rounded-full bg-[#FFE000]/30 px-2.5 py-0.5 text-xs font-semibold text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]"
                                            >
                                                {{ $service->service_name }}
                                            </span>
                                        @empty
                                            <span class="rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-semibold text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200">
                                                {{ __('Site Visit') }}
                                            </span>
                                        @endforelse
                                    </div>

                                    <span class="inline-flex shrink-0 items-center rounded-full px-3 py-0.5 text-xs font-bold {{ $this->statusPillClasses($cardAppointment->status) }}">
                                        {{ $isUnassignedCard ? __('Action Required') : ucfirst($cardAppointment->status) }}
                                    </span>
                                </div>

                                @if ($isUnassignedCard)
                                    <div class="rounded-xl border border-dashed border-orange-300 bg-white/80 p-3.5 text-xs text-zinc-700 dark:border-orange-800 dark:bg-zinc-900/70 dark:text-zinc-300">
                                        @if ($hasQualifiedStaff)
                                            <p class="font-semibold text-zinc-950 dark:text-white">
                                                {{ __('Schedule Pending — Choose an Available Date') }}
                                            </p>
                                            <p class="mt-1 leading-relaxed">
                                                {{ __('No qualified specialist was free on your 1st or 2nd choice dates for this service. Pick an open arrival window below to lock your visit.') }}
                                            </p>
                                        @else
                                            <p class="font-semibold text-zinc-950 dark:text-white">
                                                {{ __('Specialist Being Arranged') }}
                                            </p>
                                            <p class="mt-1 leading-relaxed" data-test="zero-staff-notice-{{ $cardAppointment->id }}">
                                                {{ __('Our team is arranging a qualified specialist for this service and will email you as soon as dates open.') }}
                                            </p>
                                        @endif
                                    </div>
                                @else
                                    <dl class="grid grid-cols-1 gap-2.5 text-xs sm:grid-cols-2">
                                        <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800/60">
                                            <dt class="font-medium text-zinc-500 dark:text-zinc-400">{{ __('Date') }}</dt>
                                            <dd class="mt-0.5 font-bold text-zinc-950 dark:text-white">
                                                {{ $cardAppointment->scheduled_date?->format('l, F j, Y') ?? __('To be scheduled') }}
                                            </dd>
                                        </div>

                                        <div class="rounded-xl bg-zinc-50 p-3 dark:bg-zinc-800/60">
                                            <dt class="font-medium text-zinc-500 dark:text-zinc-400">{{ __('Arrival Window') }}</dt>
                                            <dd class="mt-0.5 font-bold text-zinc-950 dark:text-white">
                                                {{ $cardAppointment->formattedTimeRange() }}
                                            </dd>
                                        </div>

                                        @if ($cardAppointment->clientVisibleStaffName())
                                            <div class="rounded-xl bg-zinc-50 p-3 sm:col-span-2 dark:bg-zinc-800/60">
                                                <dt class="font-medium text-zinc-500 dark:text-zinc-400">{{ __('Assigned Technician') }}</dt>
                                                <dd class="mt-0.5 font-semibold text-zinc-900 dark:text-zinc-100">
                                                    {{ $cardAppointment->clientVisibleStaffName() }}
                                                </dd>
                                            </div>
                                        @endif
                                    </dl>

                                    @if ($isWithinCutoff && ! in_array($cardAppointment->status, ['quoted', 'completed', 'cancelled'], true))
                                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-900 dark:bg-amber-950/50 dark:text-amber-200">
                                            {{ __('Locked inside 24-hour cutoff window.') }}
                                        </p>
                                    @endif
                                @endif
                            </div>

                            <div class="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                                @if ($isUnassignedCard)
                                    @if ($hasQualifiedStaff && $canModifyCard)
                                        <button
                                            type="button"
                                            wire:click="openChooseDateModal({{ $cardAppointment->id }})"
                                            data-test="choose-date-button-{{ $cardAppointment->id }}"
                                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
                                        >
                                            <flux:icon.calendar-days class="size-4" />
                                            <span>{{ __('Choose Available Date') }}</span>
                                        </button>
                                    @endif

                                    <button
                                        type="button"
                                        wire:click="openCancelModal({{ $cardAppointment->id }})"
                                        @disabled(! $canModifyCard)
                                        data-test="cancel-service-button-{{ $cardAppointment->id }}"
                                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-red-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-45"
                                    >
                                        <flux:icon.x-circle class="size-4" />
                                        <span>{{ __('Cancel Service') }}</span>
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        wire:click="openRescheduleModal({{ $cardAppointment->id }})"
                                        @disabled(! $canModifyCard)
                                        data-test="reschedule-button-{{ $cardAppointment->id }}"
                                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:cursor-not-allowed disabled:opacity-45"
                                    >
                                        <flux:icon.calendar-days class="size-4" />
                                        <span>{{ __('Reschedule') }}</span>
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="openCancelModal({{ $cardAppointment->id }})"
                                        @disabled(! $canModifyCard)
                                        data-test="cancel-booking-button-{{ $cardAppointment->id }}"
                                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-red-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-45"
                                    >
                                        <flux:icon.x-circle class="size-4" />
                                        <span>{{ __('Cancel') }}</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="rounded-2xl border border-dashed border-zinc-300 bg-white p-6 text-center text-sm text-zinc-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400">
                    <p>{{ __('No appointment slot is currently scheduled for this inquiry.') }}</p>
                    @if ($this->canRescheduleOrCancel)
                        <button
                            type="button"
                            wire:click="openRescheduleModal"
                            data-test="reschedule-button"
                            class="mt-3 inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950"
                        >
                            {{ __('Pick an Available Slot') }}
                        </button>
                    @endif
                </div>
            @endif
        </div>

        {{-- Client & Inquiry Details --}}
        <div class="rounded-2xl border border-zinc-200/90 bg-white p-6 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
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
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('City / Municipality') }}</dt>
                    <dd class="mt-0.5 text-zinc-800 dark:text-zinc-200">{{ $this->inquiry->city ?: '—' }}</dd>
                </div>

                <div class="sm:col-span-2">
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
    </section>

    {{-- Edit Inquiry Modal --}}
    <flux:modal wire:model="showEditModal" scroll="body" class="w-full max-w-xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">{{ __('Edit Inquiry Details') }}</flux:heading>
                <flux:text class="mt-1 text-sm">{{ __('Update your phone number, street address, or project description.') }}</flux:text>
            </div>

            @error('inquiry')
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-medium text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-300">
                    {{ $message }}
                </div>
            @enderror

            <form wire:submit="updateInquiry" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="clientPhone" :label="__('Phone Number*')" type="text" required />
                    <flux:input wire:model="clientAddress" :label="__('Street / Barangay Address*')" type="text" required />
                </div>

                {{-- Locked Services & Municipality --}}
                <div
                    data-test="locked-inquiry-fields"
                    class="space-y-3 rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-xs dark:border-zinc-700 dark:bg-zinc-800/60"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                            {{ __('Locked Scheduling Details') }}
                        </span>
                        <span class="rounded-full bg-zinc-200 px-2.5 py-0.5 text-[11px] font-semibold text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200">
                            {{ __('Read-only') }}
                        </span>
                    </div>

                    <div>
                        <p class="font-medium text-zinc-500 dark:text-zinc-400">{{ __('City / Municipality') }}</p>
                        <p class="mt-0.5 font-semibold text-zinc-900 dark:text-white">{{ $this->inquiry->city ?: '—' }}</p>
                    </div>

                    <div>
                        <p class="font-medium text-zinc-500 dark:text-zinc-400">{{ __('Services Requested') }}</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            @forelse ($this->inquiry->services as $service)
                                <span
                                    wire:key="locked-service-{{ $service->id }}"
                                    class="rounded-full bg-[#FFE000]/30 px-2.5 py-0.5 text-xs font-semibold text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]"
                                >
                                    {{ $service->service_name }}
                                </span>
                            @empty
                                <span class="text-zinc-500">—</span>
                            @endforelse
                        </div>
                    </div>

                    <p class="leading-relaxed text-zinc-600 dark:text-zinc-300">
                        {{ __('Services and municipality cannot be changed after booking because specialists and arrival windows are matched to them. Need a different service or location?') }}
                        <a href="{{ route('inquiry-form') }}" class="font-bold text-zinc-950 underline hover:text-[#D4A800] dark:text-[#FFE000]">
                            {{ __('Submit a new inquiry') }}
                        </a>.
                    </p>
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

    {{-- Choose Date / Reschedule Modal --}}
    <flux:modal wire:model="showRescheduleModal" scroll="body" class="w-full max-w-xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">
                    {{ $slotModalMode === 'choose_date' ? __('Choose an Available Visit Date') : __('Reschedule Appointment') }}
                </flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Only verified open arrival windows for qualified specialists are shown below.') }}
                </flux:text>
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
                        {{ __('Verified Open Arrival Windows') }}
                    </p>
                    <div class="mt-2 grid max-h-48 grid-cols-1 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
                        @foreach (array_slice($this->availableSlots, 0, 10) as $slot)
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
            @else
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                    {{ __('No open slots were found in the next 14 days for this specialty. You may try choosing another date below or contact our team directly.') }}
                </div>
            @endif

            <form wire:submit="reschedule" class="space-y-4 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                <flux:input
                    wire:model.live="newDate"
                    :loading="false"
                    :label="__('Select Date*')"
                    type="date"
                    min="{{ now()->addDay()->format('Y-m-d') }}"
                    required
                />

                <div>
                    <span class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('Select Arrival Window*') }}</span>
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
                        data-test="confirm-schedule-button"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ $slotModalMode === 'choose_date' ? __('Confirm Selected Date') : __('Confirm New Schedule') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>

    {{-- Cancel Confirmation Modal --}}
    <flux:modal wire:model="showCancelModal" scroll="body" class="w-full max-w-md p-6">
        <div class="space-y-4">
            <div class="pr-8">
                <flux:heading size="lg">
                    {{ $this->activeAppointment?->status === 'unassigned' ? __('Cancel This Service Request?') : __('Cancel This Booking?') }}
                </flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Cancelling will immediately release your appointment slot (or close this pending service request). This action cannot be undone online.') }}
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
                <flux:button type="button" variant="danger" wire:click="cancel" wire:loading.attr="disabled" data-test="confirm-cancel-button">
                    {{ __('Yes, Cancel') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
