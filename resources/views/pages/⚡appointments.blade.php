<?php

use App\Models\Appointment;
use App\Models\InquiryNote;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AppointmentAvailabilityService;
use App\Services\BookingNotificationService;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Appointment Management')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filter = 'all';

    public string $statusFilter = 'all';

    public string $serviceFilter = 'all';

    public string $dateFilter = '';

    public ?int $viewingAppointmentId = null;

    public bool $showDetailsModal = false;

    public string $adminNote = '';

    public bool $showAssignModal = false;

    public ?int $assigningAppointmentId = null;

    public string $assignStaffId = '';

    public string $assignDate = '';

    public string $assignPeriod = 'morning';

    public bool $confirmDispatcherOverride = false;

    public int $overrideConflictCount = 0;

    /**
     * @var list<string>
     */
    public array $overrideConflictCities = [];

    public bool $overrideVehicleExceeds = false;

    public int $overrideVehiclesAfter = 0;

    public int $overrideMaxVehicles = SystemSetting::DEFAULT_VEHICLE_CAPACITY;

    public bool $showVehicleModal = false;

    public int|string $vehicleCapacityInput = SystemSetting::DEFAULT_VEHICLE_CAPACITY;

    public bool $showVehicleAlertModal = false;

    /**
     * @var list<string>
     */
    public array $assignMissingSkills = [];

    public bool $showSkillWarningModal = false;

    public string $skillWarningSource = 'inline';

    public ?int $skillWarningAppointmentId = null;

    public ?int $skillWarningStaffId = null;

    public string $skillWarningStaffName = '';

    /**
     * @var list<string>
     */
    public array $skillWarningStaffSkills = [];

    /**
     * @var list<string>
     */
    public array $skillWarningMissingSkills = [];

    public int $skillWarningWindowConflictCount = 0;

    public int $skillWarningDismissCount = 0;

    public function mount(): void
    {
        Gate::authorize('manage-appointments');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedServiceFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDateFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'filter', 'statusFilter', 'serviceFilter', 'dateFilter']);
        $this->resetPage();
    }

    /**
     * @return array{total: int, pending: int, unassigned: int, needs_followup: int, ongoing: int, quoted: int, completed: int, cancelled: int, assigned: int}
     */
    #[Computed]
    public function stats(): array
    {
        $counts = Appointment::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw('SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END) as unassigned')
            ->selectRaw('SUM(CASE WHEN user_id IS NOT NULL THEN 1 ELSE 0 END) as assigned')
            ->selectRaw("SUM(CASE WHEN status = 'ongoing' THEN 1 ELSE 0 END) as ongoing")
            ->selectRaw("SUM(CASE WHEN status = 'quoted' THEN 1 ELSE 0 END) as quoted")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->first();

        return [
            'total' => (int) ($counts?->total ?? 0),
            'pending' => (int) ($counts?->pending ?? 0),
            'unassigned' => (int) ($counts?->unassigned ?? 0),
            'needs_followup' => Appointment::query()->needsDateFollowUp()->count(),
            'assigned' => (int) ($counts?->assigned ?? 0),
            'ongoing' => (int) ($counts?->ongoing ?? 0),
            'quoted' => (int) ($counts?->quoted ?? 0),
            'completed' => (int) ($counts?->completed ?? 0),
            'cancelled' => (int) ($counts?->cancelled ?? 0),
        ];
    }

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function services(): Collection
    {
        return Service::query()
            ->orderBy('service_name')
            ->get(['id', 'service_name']);
    }

    /**
     * @return LengthAwarePaginator<int, Appointment>
     */
    #[Computed]
    public function appointments(): LengthAwarePaginator
    {
        return Appointment::query()
            ->with(['client', 'inquiry.services', 'services', 'assignedStaff'])
            ->when($this->filter === 'unassigned', fn ($query) => $query->whereNull('user_id'))
            ->when($this->filter === 'assigned', fn ($query) => $query->whereNotNull('user_id'))
            ->when($this->statusFilter === 'needs_followup', fn ($query) => $query->needsDateFollowUp())
            ->when($this->statusFilter !== 'all' && $this->statusFilter !== 'needs_followup', fn ($query) => $query->where('status', $this->statusFilter))
            ->when($this->serviceFilter !== 'all', function ($query): void {
                $serviceId = (int) $this->serviceFilter;

                $query->where(function ($serviceScope) use ($serviceId): void {
                    $serviceScope
                        ->whereHas('services', fn ($sub) => $sub->where('services.id', $serviceId))
                        ->orWhereHas('inquiry.services', fn ($sub) => $sub->where('services.id', $serviceId));
                });
            })
            ->when($this->dateFilter !== '', fn ($query) => $query->whereDate('scheduled_date', $this->dateFilter))
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';
                $numericTerm = ltrim(trim($this->search), '#');

                $query->where(function ($subQuery) use ($term, $numericTerm): void {
                    $subQuery
                        ->when(ctype_digit($numericTerm), function ($idQuery) use ($numericTerm): void {
                            $id = (int) $numericTerm;
                            $idQuery->where('inquiry_id', $id)->orWhere('id', $id);
                        })
                        ->orWhereHas('client', function ($clientQuery) use ($term): void {
                            $clientQuery
                                ->where('name', 'like', $term)
                                ->orWhere('email', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        })
                        ->orWhereHas('services', fn ($serviceQuery) => $serviceQuery->where('service_name', 'like', $term))
                        ->orWhereHas('inquiry', function ($inquiryQuery) use ($term): void {
                            $inquiryQuery
                                ->where('job_description', 'like', $term)
                                ->orWhere('city', 'like', $term)
                                ->orWhereHas('services', fn ($serviceQuery) => $serviceQuery->where('service_name', 'like', $term));
                        });
                });
            })
            ->orderByRaw('CASE WHEN scheduled_date IS NULL THEN 0 ELSE 1 END')
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->orderByDesc('id')
            ->paginate(10);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function availableStaff(): Collection
    {
        return User::query()
            ->availableStaff()
            ->with('services:id,service_name')
            ->orderBy('fname')
            ->orderBy('lname')
            ->get();
    }

    /**
     * Active assigned appointments on the currently visible dates, used to avoid per-row conflict queries.
     *
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function slotAssignments(): Collection
    {
        $dates = collect($this->appointments->items())
            ->map(fn (Appointment $appointment): ?string => $appointment->scheduled_date?->toDateString())
            ->filter()
            ->unique()
            ->values();

        if ($dates->isEmpty()) {
            return new Collection;
        }

        return Appointment::query()
            ->whereNotNull('user_id')
            ->whereNotNull('scheduled_date')
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->where(function ($query) use ($dates): void {
                foreach ($dates as $date) {
                    $query->orWhereDate('scheduled_date', $date);
                }
            })
            ->get(['id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);
    }

    #[Computed]
    public function vehicleCapacity(): int
    {
        return SystemSetting::vehicleCapacity();
    }

    /**
     * @return array{
     *     full_windows: list<array{
     *         date: string,
     *         formatted_date: string,
     *         period: string,
     *         window_label: string,
     *         vehicles_used: int,
     *         max_vehicles: int,
     *         affected_appointments: list<array{
     *             appointment_id: int,
     *             inquiry_id: int,
     *             client_name: string,
     *             client_email: string,
     *             city: string,
     *             services: string,
     *             choice_label: string,
     *             waiting_label: string,
     *             needs_follow_up: bool,
     *             date_reminder_count: int,
     *             date_reminder_sent_at_formatted: ?string
     *         }>
     *     }>,
     *     affected_count: int,
     *     full_window_count: int
     * }
     */
    #[Computed]
    public function vehicleAlerts(): array
    {
        return app(AppointmentAvailabilityService::class)->getFullVehicleWindowAlerts();
    }

    public function openVehicleAlertModal(): void
    {
        Gate::authorize('manage-appointments');

        unset($this->vehicleAlerts);
        $this->showVehicleAlertModal = true;
    }

    public function openManualAssignFromAlert(int $appointmentId): void
    {
        Gate::authorize('manage-appointments');

        $this->showVehicleAlertModal = false;
        $this->openManualAssignModal($appointmentId);
    }

    public function openVehicleCapacityFromAlert(): void
    {
        Gate::authorize('manage-appointments');

        $this->showVehicleAlertModal = false;
        $this->openVehicleModal();
    }

    public function sendStaffBusyReminder(
        int $appointmentId,
        ?string $date = null,
        ?string $period = null,
        ?BookingNotificationService $notificationService = null,
    ): void {
        Gate::authorize('manage-appointments');

        $notificationService ??= app(BookingNotificationService::class);

        $appointment = Appointment::query()
            ->with(['client', 'inquiry.services', 'services'])
            ->findOrFail($appointmentId);

        if ($appointment->inquiry === null || $appointment->client === null || blank($appointment->client->email)) {
            Flux::toast(
                variant: 'danger',
                text: __('Unable to send reminder because this booking has no client email address.'),
            );

            return;
        }

        $busyScheduleLabel = $this->formatBusyScheduleLabel($date, $period);

        $notificationService->sendStaffBusyRescheduleReminder(
            inquiry: $appointment->inquiry,
            appointment: $appointment,
            busyScheduleLabel: $busyScheduleLabel,
        );

        unset($this->appointments, $this->stats, $this->viewingAppointment, $this->vehicleAlerts);

        Flux::toast(
            variant: 'success',
            text: __('Reminder sent to :email asking them to choose another date/time.', [
                'email' => $appointment->client->email,
            ]),
        );
    }

    public function sendStaffBusyReminderFromAssignModal(BookingNotificationService $notificationService): void
    {
        Gate::authorize('manage-appointments');

        if ($this->assigningAppointmentId === null) {
            return;
        }

        $this->sendStaffBusyReminder(
            appointmentId: $this->assigningAppointmentId,
            date: $this->assignDate !== '' ? $this->assignDate : null,
            period: $this->assignPeriod !== '' ? $this->assignPeriod : null,
            notificationService: $notificationService,
        );

        $this->showAssignModal = false;
        $this->confirmDispatcherOverride = false;
        $this->overrideVehicleExceeds = false;
    }

    protected function formatBusyScheduleLabel(?string $date, ?string $period): ?string
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        try {
            $formattedDate = Carbon::parse($date)->format('D, M j, Y');
        } catch (Throwable) {
            return null;
        }

        if ($period !== null && isset(Appointment::SLOT_TIMES[$period])) {
            return "{$formattedDate} — ".Appointment::SLOT_TIMES[$period]['label'];
        }

        return $formattedDate;
    }

    public function openVehicleModal(): void
    {
        Gate::authorize('manage-appointments');

        $this->resetValidation();
        $this->vehicleCapacityInput = SystemSetting::vehicleCapacity();
        $this->showVehicleModal = true;
    }

    public function saveVehicleCapacity(): void
    {
        Gate::authorize('manage-appointments');

        $validated = $this->validate([
            'vehicleCapacityInput' => ['required', 'integer', 'min:1', 'max:50'],
        ], [
            'vehicleCapacityInput.required' => __('Please enter the number of available company vehicles.'),
            'vehicleCapacityInput.integer' => __('Vehicle count must be a whole number.'),
            'vehicleCapacityInput.min' => __('At least 1 vehicle is required.'),
            'vehicleCapacityInput.max' => __('Vehicle count cannot exceed 50.'),
        ]);

        SystemSetting::setVehicleCapacity((int) $validated['vehicleCapacityInput']);
        unset($this->vehicleCapacity, $this->vehicleAlerts);
        $this->showVehicleModal = false;

        if ($this->showAssignModal) {
            $this->refreshOverrideConflictState();
        }

        Flux::toast(
            variant: 'success',
            text: __('Company vehicle capacity updated to :count per arrival window.', [
                'count' => (int) $validated['vehicleCapacityInput'],
            ]),
        );
    }

    #[Computed]
    public function viewingAppointment(): ?Appointment
    {
        if ($this->viewingAppointmentId === null) {
            return null;
        }

        return Appointment::query()
            ->with(['client', 'inquiry.services', 'services', 'assignedStaff', 'notes.author'])
            ->find($this->viewingAppointmentId);
    }

    #[Computed]
    public function assigningAppointment(): ?Appointment
    {
        if ($this->assigningAppointmentId === null) {
            return null;
        }

        return Appointment::query()
            ->with(['client', 'inquiry.services', 'services', 'assignedStaff'])
            ->find($this->assigningAppointmentId);
    }

    public function viewAppointment(int $appointmentId): void
    {
        Gate::authorize('manage-appointments');

        $this->resetValidation();
        $this->adminNote = '';
        $this->viewingAppointmentId = $appointmentId;
        unset($this->viewingAppointment);
        $this->showDetailsModal = true;
    }

    public function addAdminNote(): void
    {
        Gate::authorize('manage-appointments');

        if ($this->viewingAppointmentId === null) {
            return;
        }

        $appointment = Appointment::query()->findOrFail($this->viewingAppointmentId);

        $validated = $this->validate([
            'adminNote' => ['required', 'string', 'min:3', 'max:1500'],
        ], [
            'adminNote.required' => __('Please enter a note before saving.'),
            'adminNote.min' => __('Note must be at least 3 characters.'),
        ]);

        InquiryNote::create([
            'inquiry_id' => $appointment->inquiry_id,
            'appointment_id' => $appointment->id,
            'user_id' => Auth::id(),
            'note' => trim($validated['adminNote']),
        ]);

        $this->adminNote = '';
        unset($this->viewingAppointment);

        Flux::toast(
            variant: 'success',
            text: __('Internal note saved.'),
        );
    }

    /**
     * Return staff selectable for a given appointment (available & free in that time slot, plus currently assigned staff).
     *
     * @return Collection<int, User>
     */
    public function staffOptionsFor(Appointment $appointment): Collection
    {
        if ($appointment->scheduled_date === null || $appointment->start_time === null || $appointment->end_time === null) {
            return $this->availableStaff;
        }

        $appointmentDate = $appointment->scheduled_date->toDateString();

        $busyStaffIds = $this->slotAssignments
            ->filter(fn (Appointment $other): bool => $other->id !== $appointment->id
                && $other->scheduled_date?->toDateString() === $appointmentDate
                && $other->start_time < $appointment->end_time
                && $other->end_time > $appointment->start_time
            )
            ->pluck('user_id')
            ->all();

        $options = $this->availableStaff
            ->reject(fn (User $staff): bool => $staff->id !== $appointment->user_id && in_array($staff->id, $busyStaffIds, true))
            ->values();

        if ($appointment->assignedStaff !== null && ! $options->contains('id', $appointment->assignedStaff->id)) {
            $options->prepend($appointment->assignedStaff);
        }

        return $options;
    }

    public function openManualAssignModal(int $appointmentId, ?string $prefillStaffId = null): void
    {
        Gate::authorize('manage-appointments');

        $this->resetValidation();
        $appointment = Appointment::query()->findOrFail($appointmentId);

        $this->assigningAppointmentId = $appointment->id;
        $this->assignStaffId = $prefillStaffId ?? (string) ($appointment->user_id ?? '');
        $this->assignDate = $appointment->scheduled_date?->toDateString() ?? now()->addDay()->toDateString();
        $this->assignPeriod = $this->resolvePeriodFromTime($appointment->start_time);
        $this->confirmDispatcherOverride = false;

        $this->refreshOverrideConflictState();
        $this->refreshAssignSkillState();
        unset($this->assigningAppointment);
        $this->showAssignModal = true;
    }

    public function updatedAssignStaffId(): void
    {
        $this->confirmDispatcherOverride = false;
        $this->refreshOverrideConflictState();
        $this->refreshAssignSkillState();
    }

    public function updatedAssignDate(): void
    {
        $this->confirmDispatcherOverride = false;
        $this->refreshOverrideConflictState();
    }

    public function updatedAssignPeriod(): void
    {
        $this->confirmDispatcherOverride = false;
        $this->refreshOverrideConflictState();
    }

    public function saveManualAssignment(
        BookingNotificationService $notificationService,
        bool $bypassSkillWarning = false,
    ): void {
        Gate::authorize('manage-appointments');

        $appointment = Appointment::query()
            ->with(['client', 'inquiry.services', 'services', 'assignedStaff'])
            ->findOrFail($this->assigningAppointmentId);

        $validated = $this->validate([
            'assignStaffId' => ['required', 'integer', 'exists:users,id'],
            'assignDate' => ['required', 'date'],
            'assignPeriod' => ['required', 'in:morning,afternoon'],
        ], [
            'assignStaffId.required' => __('Please select a staff member.'),
        ]);

        $staff = User::query()
            ->availableStaff()
            ->with('services:id,service_name')
            ->find((int) $validated['assignStaffId']);

        if ($staff === null) {
            $this->addError('assignStaffId', __('Selected staff member is not available.'));

            return;
        }

        $targetDate = Carbon::parse($validated['assignDate'])->toDateString();
        $slot = Appointment::SLOT_TIMES[$validated['assignPeriod']];

        $conflictInfo = $this->countStaffVisitsInWindow(
            $staff->id,
            $targetDate,
            $validated['assignPeriod'],
            $appointment->id,
        );

        $vehicleInfo = $this->checkVehicleCapacityInWindow(
            $staff->id,
            $appointment->inquiry_id,
            $targetDate,
            $validated['assignPeriod'],
            $appointment->id,
        );

        $this->overrideConflictCount = $conflictInfo['count'];
        $this->overrideConflictCities = $conflictInfo['cities'];
        $this->overrideVehicleExceeds = $vehicleInfo['exceeds'];
        $this->overrideVehiclesAfter = $vehicleInfo['used_after'];
        $this->overrideMaxVehicles = $vehicleInfo['max'];

        $requiresOverride = $conflictInfo['count'] >= 1 || $vehicleInfo['exceeds'];

        if ($requiresOverride && ! $this->confirmDispatcherOverride) {
            $errorMessage = match (true) {
                $conflictInfo['count'] >= 1 && $vehicleInfo['exceeds'] => __(
                    'This staff member already has :count visit(s) and vehicle capacity (:after/:max) would be exceeded in this window. Please confirm the dispatcher override.',
                    [
                        'count' => $conflictInfo['count'],
                        'after' => $vehicleInfo['used_after'],
                        'max' => $vehicleInfo['max'],
                    ]
                ),
                $vehicleInfo['exceeds'] => __(
                    'Vehicle capacity reached (:after of :max vehicles would be in use for this window). Please confirm the dispatcher override.',
                    [
                        'after' => $vehicleInfo['used_after'],
                        'max' => $vehicleInfo['max'],
                    ]
                ),
                default => __(
                    'This staff member already has :count visit(s) in this window. Please confirm the dispatcher override.',
                    [
                        'count' => $conflictInfo['count'],
                    ]
                ),
            };

            $this->addError('confirmDispatcherOverride', $errorMessage);

            return;
        }

        $missingSkills = $this->missingSkillsFor($appointment, $staff);

        if (! $bypassSkillWarning && $missingSkills !== []) {
            $this->populateSkillWarningState(
                source: 'manual',
                appointment: $appointment,
                staff: $staff,
                missingSkills: $missingSkills,
                windowConflictCount: $conflictInfo['count'],
            );
            $this->showAssignModal = false;
            $this->showSkillWarningModal = true;

            return;
        }

        $wasUnassigned = $appointment->status === 'unassigned';
        $previousStaff = $appointment->assignedStaff;
        $isSkillOverride = $missingSkills !== [];
        $isOverride = $requiresOverride || $isSkillOverride;

        DB::transaction(function () use ($appointment, $staff, $targetDate, $slot, $wasUnassigned): void {
            $newStatus = $wasUnassigned ? 'pending' : $appointment->status;

            $appointment->update([
                'user_id' => $staff->id,
                'scheduled_date' => $targetDate,
                'start_time' => $slot['start'],
                'end_time' => $slot['end'],
                'status' => $newStatus,
                'reminder_sent_at' => null,
            ]);

            $appointment->inquiry?->syncStatusFromAppointments();
        });

        if ($requiresOverride) {
            Log::warning('Admin dispatcher override applied', [
                'admin_id' => Auth::id(),
                'appointment_id' => $appointment->id,
                'staff_id' => $staff->id,
                'scheduled_date' => $targetDate,
                'period' => $validated['assignPeriod'],
                'existing_visits_in_window' => $conflictInfo['count'],
                'existing_cities' => $conflictInfo['cities'],
                'vehicle_override' => $vehicleInfo['exceeds'],
                'vehicles_needed' => $vehicleInfo['used_after'],
                'max_vehicles' => $vehicleInfo['max'],
            ]);
        }

        if ($isSkillOverride) {
            Log::warning('Admin assigned staff without required service skill(s)', [
                'admin_id' => Auth::id(),
                'appointment_id' => $appointment->id,
                'staff_id' => $staff->id,
                'missing_skills' => $missingSkills,
                'scheduled_date' => $targetDate,
                'period' => $validated['assignPeriod'],
                'existing_visits_in_window' => $conflictInfo['count'],
            ]);
        }

        $refreshed = $appointment->fresh(['client', 'inquiry.services', 'services', 'assignedStaff']);

        if ($refreshed !== null) {
            if ($refreshed->isDispatched()) {
                $summary = __('Your ongoing visit has been updated to :date (:window) with :staff.', [
                    'date' => Carbon::parse($targetDate)->format('l, F j, Y'),
                    'window' => $refreshed->formattedTimeRange(),
                    'staff' => $staff->name,
                ]);
            } else {
                $summary = $wasUnassigned
                    ? __('Our dispatcher scheduled your visit for :date (:window). Your technician details will be shared once dispatched.', [
                        'date' => Carbon::parse($targetDate)->format('l, F j, Y'),
                        'window' => $refreshed->formattedTimeRange(),
                    ])
                    : __('Your appointment schedule has been updated to :date (:window). Your technician details will be shared once dispatched.', [
                        'date' => Carbon::parse($targetDate)->format('l, F j, Y'),
                        'window' => $refreshed->formattedTimeRange(),
                    ]);
            }

            $notificationService->notifyAdminUpdatedAppointment(
                appointment: $refreshed,
                summary: $summary,
                isOverride: $isOverride,
                previousStaff: $previousStaff,
            );
        }

        unset($this->appointments, $this->slotAssignments, $this->stats, $this->viewingAppointment, $this->assigningAppointment, $this->vehicleAlerts);
        $this->showAssignModal = false;
        $this->confirmDispatcherOverride = false;
        $this->overrideVehicleExceeds = false;
        $this->assignMissingSkills = [];

        Flux::toast(
            variant: 'success',
            text: $isSkillOverride
                ? __(':name assigned despite missing required skill(s), and client notified.', ['name' => $staff->name])
                : ($requiresOverride
                    ? __(':name assigned with dispatcher override and client notified.', ['name' => $staff->name])
                    : __(':name assigned and client notified.', ['name' => $staff->name])),
        );
    }

    public function sendDateSelectionReminder(int $appointmentId, BookingNotificationService $notificationService): void
    {
        Gate::authorize('manage-appointments');

        $appointment = Appointment::query()
            ->with(['client', 'inquiry.services', 'services'])
            ->findOrFail($appointmentId);

        if ($appointment->status !== 'unassigned' || $appointment->inquiry === null) {
            Flux::toast(
                variant: 'danger',
                text: __('Date-selection reminders can only be sent for unassigned appointments.'),
            );

            return;
        }

        $notificationService->sendDateSelectionReminder($appointment->inquiry, $appointment);

        unset($this->appointments, $this->stats, $this->viewingAppointment, $this->vehicleAlerts);

        Flux::toast(
            variant: 'success',
            text: __('Date-selection reminder email queued for :email.', ['email' => $appointment->client?->email ?? __('client')]),
        );
    }

    public function assignStaff(
        int $appointmentId,
        string $staffId,
        ?BookingNotificationService $notificationService = null,
    ): void {
        Gate::authorize('manage-appointments');

        $notificationService ??= app(BookingNotificationService::class);

        $appointment = Appointment::query()
            ->with(['client', 'inquiry.services', 'services', 'assignedStaff'])
            ->findOrFail($appointmentId);

        if ($staffId !== '' && ($appointment->scheduled_date === null || $appointment->start_time === null)) {
            $this->openManualAssignModal($appointmentId, $staffId);

            return;
        }

        if ($staffId === '') {
            $previousStaff = $appointment->assignedStaff;

            DB::transaction(function () use ($appointment): void {
                $updates = ['user_id' => null];

                if ($appointment->status === 'ongoing') {
                    $updates['status'] = 'pending';
                }

                $appointment->update($updates);

                $appointment->inquiry?->syncStatusFromAppointments();
            });

            unset($this->appointments, $this->slotAssignments, $this->stats, $this->viewingAppointment, $this->vehicleAlerts);

            if ($previousStaff !== null && $appointment->client !== null && $appointment->inquiry !== null) {
                $notificationService->notifyAdminUpdatedAppointment(
                    appointment: $appointment->fresh(['client', 'inquiry.services', 'services', 'assignedStaff']) ?? $appointment,
                    summary: __('Your visit assignment has been updated while we confirm the attending specialist.'),
                    isOverride: false,
                    previousStaff: $previousStaff,
                );
            }

            Flux::toast(
                variant: 'success',
                text: __('Staff unassigned from appointment.'),
            );

            return;
        }

        $staff = User::query()
            ->availableStaff()
            ->with('services:id,service_name')
            ->find((int) $staffId);

        if (! $staff) {
            Flux::toast(
                variant: 'danger',
                text: __('Selected staff member is not available.'),
            );

            return;
        }

        $period = $this->resolvePeriodFromTime($appointment->start_time);
        $targetDate = $appointment->scheduled_date->toDateString();

        $conflictInfo = $this->countStaffVisitsInWindow($staff->id, $targetDate, $period, $appointment->id);
        $vehicleInfo = $this->checkVehicleCapacityInWindow(
            $staff->id,
            $appointment->inquiry_id,
            $targetDate,
            $period,
            $appointment->id,
        );
        $missingSkills = $this->missingSkillsFor($appointment, $staff);

        if ($missingSkills !== []) {
            $this->populateSkillWarningState(
                source: 'inline',
                appointment: $appointment,
                staff: $staff,
                missingSkills: $missingSkills,
                windowConflictCount: $conflictInfo['count'],
            );
            $this->showSkillWarningModal = true;

            return;
        }

        if ($conflictInfo['count'] >= 1 || $vehicleInfo['exceeds']) {
            $this->assigningAppointmentId = $appointment->id;
            $this->assignStaffId = (string) $staff->id;
            $this->assignDate = $targetDate;
            $this->assignPeriod = $period;
            $this->confirmDispatcherOverride = false;
            $this->overrideConflictCount = $conflictInfo['count'];
            $this->overrideConflictCities = $conflictInfo['cities'];
            $this->overrideVehicleExceeds = $vehicleInfo['exceeds'];
            $this->overrideVehiclesAfter = $vehicleInfo['used_after'];
            $this->overrideMaxVehicles = $vehicleInfo['max'];
            $this->assignMissingSkills = [];
            unset($this->assigningAppointment);
            $this->showAssignModal = true;

            Flux::toast(
                variant: 'warning',
                text: $vehicleInfo['exceeds'] && $conflictInfo['count'] === 0
                    ? __('Vehicle capacity reached (:after/:max in this window). Confirm override to proceed.', [
                        'after' => $vehicleInfo['used_after'],
                        'max' => $vehicleInfo['max'],
                    ])
                    : __(':name already has :count visit(s) in this window. Confirm override to proceed.', [
                        'name' => $staff->name,
                        'count' => $conflictInfo['count'],
                    ]),
            );

            return;
        }

        $previousStaff = $appointment->assignedStaff;

        DB::transaction(function () use ($appointment, $staff): void {
            $appointment->update(['user_id' => $staff->id]);

            $appointment->inquiry?->syncStatusFromAppointments();
        });

        $refreshed = $appointment->fresh(['client', 'inquiry.services', 'services', 'assignedStaff']);

        if ($refreshed !== null && $refreshed->client !== null && $refreshed->inquiry !== null) {
            $summary = $refreshed->isDispatched()
                ? __(':staff has been assigned to your ongoing visit on :date (:window).', [
                    'staff' => $staff->name,
                    'date' => $refreshed->scheduled_date?->format('l, F j, Y') ?? '',
                    'window' => $refreshed->formattedTimeRange(),
                ])
                : __('Your scheduled visit on :date (:window) has been updated. Your technician details will be shared once dispatched.', [
                    'date' => $refreshed->scheduled_date?->format('l, F j, Y') ?? '',
                    'window' => $refreshed->formattedTimeRange(),
                ]);

            $notificationService->notifyAdminUpdatedAppointment(
                appointment: $refreshed,
                summary: $summary,
                isOverride: false,
                previousStaff: $previousStaff,
            );
        }

        unset($this->appointments, $this->slotAssignments, $this->stats, $this->viewingAppointment, $this->vehicleAlerts);

        Flux::toast(
            variant: 'success',
            text: __(':name assigned to appointment.', ['name' => $staff->name]),
        );
    }

    public function cancelSkillWarning(): void
    {
        $source = $this->skillWarningSource;
        $this->resetSkillWarningState();
        $this->skillWarningDismissCount++;

        if ($source === 'manual' && $this->assigningAppointmentId !== null) {
            $this->showAssignModal = true;
        }
    }

    public function confirmSkillMismatchAssignment(BookingNotificationService $notificationService): void
    {
        Gate::authorize('manage-appointments');

        if ($this->skillWarningSource === 'manual') {
            $this->showSkillWarningModal = false;
            $this->saveManualAssignment($notificationService, bypassSkillWarning: true);
            $this->resetSkillWarningState();

            return;
        }

        $appointmentId = $this->skillWarningAppointmentId;
        $staffId = $this->skillWarningStaffId;

        if ($appointmentId === null || $staffId === null) {
            $this->resetSkillWarningState();

            return;
        }

        $appointment = Appointment::query()
            ->with(['client', 'inquiry.services', 'services', 'assignedStaff'])
            ->find($appointmentId);

        $staff = User::query()
            ->availableStaff()
            ->with('services:id,service_name')
            ->find($staffId);

        if ($appointment === null || $staff === null) {
            $this->resetSkillWarningState();

            Flux::toast(
                variant: 'danger',
                text: __('Unable to complete assignment. Appointment or staff member is no longer available.'),
            );

            return;
        }

        $missingSkills = $this->missingSkillsFor($appointment, $staff);
        $previousStaff = $appointment->assignedStaff;

        $conflictCount = 0;

        if ($appointment->scheduled_date !== null && $appointment->start_time !== null) {
            $period = $this->resolvePeriodFromTime($appointment->start_time);
            $conflictCount = $this->countStaffVisitsInWindow(
                $staff->id,
                $appointment->scheduled_date->toDateString(),
                $period,
                $appointment->id,
            )['count'];
        }

        DB::transaction(function () use ($appointment, $staff): void {
            $appointment->update(['user_id' => $staff->id]);

            $appointment->inquiry?->syncStatusFromAppointments();
        });

        Log::warning('Admin assigned staff without required service skill(s)', [
            'admin_id' => Auth::id(),
            'appointment_id' => $appointment->id,
            'staff_id' => $staff->id,
            'missing_skills' => $missingSkills,
            'existing_visits_in_window' => $conflictCount,
        ]);

        $refreshed = $appointment->fresh(['client', 'inquiry.services', 'services', 'assignedStaff']);

        if ($refreshed !== null && $refreshed->client !== null && $refreshed->inquiry !== null) {
            $summary = $refreshed->isDispatched()
                ? __(':staff has been assigned to your ongoing visit on :date (:window).', [
                    'staff' => $staff->name,
                    'date' => $refreshed->scheduled_date?->format('l, F j, Y') ?? '',
                    'window' => $refreshed->formattedTimeRange(),
                ])
                : __('Your scheduled visit on :date (:window) has been updated. Your technician details will be shared once dispatched.', [
                    'date' => $refreshed->scheduled_date?->format('l, F j, Y') ?? '',
                    'window' => $refreshed->formattedTimeRange(),
                ]);

            $notificationService->notifyAdminUpdatedAppointment(
                appointment: $refreshed,
                summary: $summary,
                isOverride: true,
                previousStaff: $previousStaff,
            );
        }

        $this->resetSkillWarningState();
        unset($this->appointments, $this->slotAssignments, $this->stats, $this->viewingAppointment, $this->vehicleAlerts);

        Flux::toast(
            variant: 'success',
            text: __(':name assigned despite missing required skill(s).', ['name' => $staff->name]),
        );
    }

    public function updateStatus(
        int $appointmentId,
        string $status,
        ?BookingNotificationService $notificationService = null,
    ): void {
        Gate::authorize('manage-appointments');

        $notificationService ??= app(BookingNotificationService::class);

        if (! in_array($status, ['pending', 'ongoing', 'quoted', 'completed', 'cancelled'], true)) {
            Flux::toast(
                variant: 'danger',
                text: __('Invalid status selected.'),
            );

            return;
        }

        $appointment = Appointment::query()
            ->with(['client', 'inquiry.services', 'services', 'assignedStaff'])
            ->findOrFail($appointmentId);

        if ($status === 'ongoing' && ($appointment->user_id === null || $appointment->scheduled_date === null)) {
            Flux::toast(
                variant: 'warning',
                text: __('Please assign a staff member and visit date before marking this appointment as ongoing.'),
            );

            return;
        }

        $wasOngoing = $appointment->status === 'ongoing';

        DB::transaction(function () use ($appointment, $status): void {
            $appointment->update(['status' => $status]);
            $appointment->inquiry?->syncStatusFromAppointments();
        });

        if ($status === 'ongoing' && ! $wasOngoing) {
            $refreshed = $appointment->fresh(['client', 'inquiry.services', 'services', 'assignedStaff']);

            if ($refreshed !== null) {
                $notificationService->notifyAppointmentDispatched($refreshed);
            }
        }

        unset($this->appointments, $this->slotAssignments, $this->stats, $this->viewingAppointment, $this->vehicleAlerts);

        Flux::toast(
            variant: 'success',
            text: match ($status) {
                'pending' => __('Appointment marked as pending.'),
                'ongoing' => $wasOngoing
                    ? __('Appointment marked as ongoing.')
                    : __('Appointment marked as ongoing. Dispatch email queued for client and staff notified.'),
                'quoted' => __('Appointment marked as quoted.'),
                'completed' => __('Appointment marked as completed.'),
                'cancelled' => __('Appointment cancelled.'),
            },
        );
    }

    public function statusPillClasses(string $status): string
    {
        return match ($status) {
            'pending' => 'bg-[#FFE000] text-zinc-950',
            'unassigned' => 'bg-orange-100 text-orange-800 dark:bg-orange-950/60 dark:text-orange-300',
            'confirmed' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
            'ongoing' => 'bg-sky-300/90 text-sky-950',
            'quoted' => 'bg-purple-200 text-purple-950 dark:bg-purple-950/60 dark:text-purple-200',
            'completed' => 'bg-green-300/90 text-green-950',
            'cancelled' => 'bg-red-400 text-white',
            default => 'bg-zinc-200 text-zinc-800',
        };
    }

    public function formatTimeRange(Appointment $appointment): string
    {
        return $appointment->formattedTimeRange();
    }

    /**
     * @return array{count: int, cities: list<string>}
     */
    protected function countStaffVisitsInWindow(int $staffId, string $date, string $period, int $excludeAppointmentId): array
    {
        $slot = Appointment::SLOT_TIMES[$period] ?? Appointment::SLOT_TIMES['morning'];

        $conflicts = Appointment::query()
            ->leftJoin('inquiries', 'appointments.inquiry_id', '=', 'inquiries.id')
            ->where('appointments.id', '!=', $excludeAppointmentId)
            ->where('appointments.user_id', $staffId)
            ->whereIn('appointments.status', Appointment::ACTIVE_STATUSES)
            ->whereNotNull('appointments.scheduled_date')
            ->whereDate('appointments.scheduled_date', $date)
            ->where('appointments.start_time', '<', $slot['end'])
            ->where('appointments.end_time', '>', $slot['start'])
            ->get(['appointments.id', 'inquiries.city as inquiry_city']);

        $cities = $conflicts
            ->pluck('inquiry_city')
            ->filter(fn (?string $city): bool => filled($city))
            ->map(fn (string $city): string => trim($city))
            ->unique()
            ->values()
            ->all();

        return [
            'count' => $conflicts->count(),
            'cities' => $cities,
        ];
    }

    /**
     * Evaluate vehicle usage before and after assigning a candidate appointment into an arrival window.
     *
     * @return array{used_before: int, used_after: int, max: int, exceeds: bool}
     */
    protected function checkVehicleCapacityInWindow(
        int $staffId,
        ?int $inquiryId,
        string $date,
        string $period,
        int $excludeAppointmentId,
    ): array {
        $slot = Appointment::SLOT_TIMES[$period] ?? Appointment::SLOT_TIMES['morning'];
        $availabilityService = app(AppointmentAvailabilityService::class);
        $maxVehicles = SystemSetting::vehicleCapacity();

        $activeAppointments = Appointment::query()
            ->where('id', '!=', $excludeAppointmentId)
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->whereNotNull('scheduled_date')
            ->whereDate('scheduled_date', $date)
            ->where('start_time', '<', $slot['end'])
            ->where('end_time', '>', $slot['start'])
            ->get(['id', 'inquiry_id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);

        $windowTrips = $availabilityService->indexWindowTrips($activeAppointments)[$date][$period] ?? [];
        $usedBefore = $availabilityService->countVehiclesUsed($windowTrips);
        $usedAfter = $availabilityService->countVehiclesUsed([
            ...$windowTrips,
            [
                'staff_id' => $staffId,
                'inquiry_id' => $inquiryId,
            ],
        ]);

        return [
            'used_before' => $usedBefore,
            'used_after' => $usedAfter,
            'max' => $maxVehicles,
            'exceeds' => $usedAfter > $maxVehicles,
        ];
    }

    protected function refreshOverrideConflictState(): void
    {
        if ($this->assignStaffId === '' || $this->assignDate === '' || $this->assigningAppointmentId === null) {
            $this->overrideConflictCount = 0;
            $this->overrideConflictCities = [];
            $this->overrideVehicleExceeds = false;
            $this->overrideVehiclesAfter = 0;
            $this->overrideMaxVehicles = SystemSetting::vehicleCapacity();

            return;
        }

        try {
            $targetDate = Carbon::parse($this->assignDate)->toDateString();
        } catch (Throwable) {
            $this->overrideConflictCount = 0;
            $this->overrideConflictCities = [];
            $this->overrideVehicleExceeds = false;
            $this->overrideVehiclesAfter = 0;
            $this->overrideMaxVehicles = SystemSetting::vehicleCapacity();

            return;
        }

        $info = $this->countStaffVisitsInWindow(
            (int) $this->assignStaffId,
            $targetDate,
            $this->assignPeriod,
            $this->assigningAppointmentId,
        );

        $inquiryId = Appointment::query()
            ->whereKey($this->assigningAppointmentId)
            ->value('inquiry_id');

        $vehicleInfo = $this->checkVehicleCapacityInWindow(
            (int) $this->assignStaffId,
            $inquiryId !== null ? (int) $inquiryId : null,
            $targetDate,
            $this->assignPeriod,
            $this->assigningAppointmentId,
        );

        $this->overrideConflictCount = $info['count'];
        $this->overrideConflictCities = $info['cities'];
        $this->overrideVehicleExceeds = $vehicleInfo['exceeds'];
        $this->overrideVehiclesAfter = $vehicleInfo['used_after'];
        $this->overrideMaxVehicles = $vehicleInfo['max'];
    }

    /**
     * Return the required service names for an appointment that the given staff member does not hold.
     *
     * @return list<string>
     */
    protected function missingSkillsFor(Appointment $appointment, User $staff): array
    {
        $appointment->loadMissing(['services:id,service_name', 'inquiry.services:id,service_name']);
        $staff->loadMissing('services:id,service_name');

        $requiredServices = $appointment->services->isNotEmpty()
            ? $appointment->services
            : ($appointment->inquiry?->services ?? new Collection);

        if ($requiredServices->isEmpty()) {
            return [];
        }

        $staffSkillIds = $staff->services
            ->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->all();

        return $requiredServices
            ->reject(fn (Service $service): bool => in_array((int) $service->id, $staffSkillIds, true))
            ->pluck('service_name')
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $missingSkills
     */
    protected function populateSkillWarningState(
        string $source,
        Appointment $appointment,
        User $staff,
        array $missingSkills,
        int $windowConflictCount,
    ): void {
        $this->skillWarningSource = $source;
        $this->skillWarningAppointmentId = $appointment->id;
        $this->skillWarningStaffId = $staff->id;
        $this->skillWarningStaffName = $staff->name;
        $this->skillWarningStaffSkills = $staff->services
            ->pluck('service_name')
            ->sort()
            ->values()
            ->all();
        $this->skillWarningMissingSkills = $missingSkills;
        $this->skillWarningWindowConflictCount = $windowConflictCount;
    }

    protected function resetSkillWarningState(): void
    {
        $this->showSkillWarningModal = false;
        $this->skillWarningSource = 'inline';
        $this->skillWarningAppointmentId = null;
        $this->skillWarningStaffId = null;
        $this->skillWarningStaffName = '';
        $this->skillWarningStaffSkills = [];
        $this->skillWarningMissingSkills = [];
        $this->skillWarningWindowConflictCount = 0;
    }

    protected function refreshAssignSkillState(): void
    {
        if ($this->assignStaffId === '' || $this->assigningAppointmentId === null) {
            $this->assignMissingSkills = [];

            return;
        }

        $appointment = Appointment::query()
            ->with(['services:id,service_name', 'inquiry.services:id,service_name'])
            ->find($this->assigningAppointmentId);

        $staff = User::query()
            ->availableStaff()
            ->with('services:id,service_name')
            ->find((int) $this->assignStaffId);

        if ($appointment === null || $staff === null) {
            $this->assignMissingSkills = [];

            return;
        }

        $this->assignMissingSkills = $this->missingSkillsFor($appointment, $staff);
    }

    protected function resolvePeriodFromTime(?string $startTime): string
    {
        if ($startTime === null) {
            return 'morning';
        }

        return $startTime >= Appointment::SLOT_TIMES['afternoon']['start'] ? 'afternoon' : 'morning';
    }
}; ?>

<div class="mx-auto max-w-7xl space-y-5">
    {{-- Hero Banner --}}
    <div class="relative overflow-hidden rounded-2xl bg-[#FFD800] shadow-xs">
        <img
            src="{{ asset('images/hero-construction.jpg') }}"
            alt=""
            class="pointer-events-none absolute inset-y-0 right-0 h-full w-3/5 object-cover object-center opacity-90"
        />
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#FFD800] via-[#FFE000]/92 to-[#FFD800]/15"></div>

        <div class="relative flex min-h-[124px] flex-col justify-between gap-4 px-6 py-6 sm:flex-row sm:items-center sm:px-8">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-zinc-950 sm:text-3xl">
                    {{ __('Appointment Management') }}
                </h1>
                <p class="mt-1 max-w-xl text-sm text-zinc-900/85">
                    {{ __('Review client bookings, manage appointment schedules, and deploy qualified staff.') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 self-start sm:self-auto">
                @if ($this->vehicleAlerts['full_window_count'] > 0)
                    <button
                        type="button"
                        wire:click="openVehicleAlertModal"
                        data-test="open-vehicle-alert-modal"
                        @class([
                            'inline-flex cursor-pointer items-center gap-2.5 rounded-xl border px-4 py-2.5 text-left shadow-sm backdrop-blur-xs transition',
                            'border-red-500/40 bg-red-600 text-white hover:bg-red-700' => $this->vehicleAlerts['affected_count'] > 0,
                            'border-amber-600/30 bg-amber-50/95 text-amber-950 hover:bg-amber-50 dark:border-amber-500/40 dark:bg-amber-950/90 dark:text-amber-100' => $this->vehicleAlerts['affected_count'] === 0,
                        ])
                    >
                        <span @class([
                            'flex size-8 shrink-0 items-center justify-center rounded-lg',
                            'bg-white/20 text-white' => $this->vehicleAlerts['affected_count'] > 0,
                            'bg-amber-200 text-amber-900 dark:bg-amber-800 dark:text-amber-100' => $this->vehicleAlerts['affected_count'] === 0,
                        ])>
                            <flux:icon.exclamation-triangle class="size-4" />
                        </span>
                        <span class="leading-tight">
                            <span @class([
                                'block text-[11px] font-semibold uppercase tracking-wider',
                                'text-red-100' => $this->vehicleAlerts['affected_count'] > 0,
                                'text-amber-700 dark:text-amber-300' => $this->vehicleAlerts['affected_count'] === 0,
                            ])>
                                {{ __('No Vehicles Alert') }}
                            </span>
                            <span class="block text-sm font-bold">
                                @if ($this->vehicleAlerts['affected_count'] > 0)
                                    {{ trans_choice(':count waiting client|:count waiting clients', $this->vehicleAlerts['affected_count'], ['count' => $this->vehicleAlerts['affected_count']]) }}
                                @else
                                    {{ trans_choice(':count full window|:count full windows', $this->vehicleAlerts['full_window_count'], ['count' => $this->vehicleAlerts['full_window_count']]) }}
                                @endif
                            </span>
                        </span>
                    </button>
                @endif

                <button
                    type="button"
                    wire:click="openVehicleModal"
                    data-test="open-vehicle-capacity-modal"
                    class="inline-flex cursor-pointer items-center gap-2.5 rounded-xl border border-zinc-950/15 bg-white/95 px-4 py-2.5 text-left text-zinc-950 shadow-sm backdrop-blur-xs transition hover:bg-white dark:border-zinc-700 dark:bg-zinc-900/95 dark:text-white dark:hover:bg-zinc-900"
                >
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-[#FFE000] text-zinc-950">
                        <flux:icon.truck class="size-4" />
                    </span>
                    <span class="leading-tight">
                        <span class="block text-[11px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                            {{ __('Company Vehicles') }}
                        </span>
                        <span class="block text-sm font-bold" data-test="vehicle-capacity-display">
                            {{ trans_choice(':count vehicle / window|:count vehicles / window', $this->vehicleCapacity, ['count' => $this->vehicleCapacity]) }}
                        </span>
                    </span>
                    <flux:icon.pencil-square class="ml-1 size-4 text-zinc-500 dark:text-zinc-400" />
                </button>
            </div>
        </div>
    </div>

    {{-- KPI Stat Cards --}}
    <div class="grid grid-cols-2 gap-3.5 sm:grid-cols-3 xl:grid-cols-6">
        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                    <flux:icon.calendar-days class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Total Appointments') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white">{{ $this->stats['total'] }}</p>
                </div>
            </div>
            <p class="mt-3 flex items-center gap-1 text-xs font-medium text-emerald-600 dark:text-emerald-400">
                <flux:icon.users class="size-3.5" />
                <span>{{ $this->availableStaff->count() }} {{ __('available staff') }}</span>
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                    <flux:icon.clock class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Pending') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white">{{ $this->stats['pending'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                <span>{{ $this->stats['unassigned'] }} {{ __('awaiting staff') }}</span>
                @if ($this->stats['needs_followup'] > 0)
                    <span class="font-semibold text-rose-600 dark:text-rose-400" data-test="kpi-needs-followup">
                        &bull; {{ $this->stats['needs_followup'] }} {{ __('needs follow-up') }}
                    </span>
                @endif
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                    <flux:icon.check-badge class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Ongoing') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white">{{ $this->stats['ongoing'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs font-medium text-emerald-600 dark:text-emerald-400">
                {{ $this->stats['assigned'] }} {{ __('staff deployed') }}
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-purple-200 text-purple-950 dark:bg-purple-950/70 dark:text-purple-200">
                    <flux:icon.document-text class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Quoted') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white">{{ $this->stats['quoted'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Quotes issued') }}
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                    <flux:icon.check-circle class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Completed') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white">{{ $this->stats['completed'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Finished jobs') }}
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-red-500 text-white">
                    <flux:icon.x-mark class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Cancelled') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white">{{ $this->stats['cancelled'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Closed bookings') }}
            </p>
        </div>
    </div>

    {{-- Search & Filter Bar --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-4">
            <flux:input
                wire:model.live.debounce.300ms="search"
                :placeholder="__('Search by name, email, phone, city, or service...')"
                icon="magnifying-glass"
            />
        </div>

        <div class="lg:col-span-2">
            <flux:select wire:model.live="statusFilter" aria-label="{{ __('Filter by status') }}">
                <flux:select.option value="all">{{ __('All Status') }}</flux:select.option>
                <flux:select.option value="unassigned">{{ __('Unassigned') }}</flux:select.option>
                <flux:select.option value="needs_followup">{{ __('Needs Follow-up (24h+)') }}</flux:select.option>
                <flux:select.option value="pending">{{ __('Pending') }}</flux:select.option>
                <flux:select.option value="ongoing">{{ __('Ongoing') }}</flux:select.option>
                <flux:select.option value="quoted">{{ __('Quoted') }}</flux:select.option>
                <flux:select.option value="completed">{{ __('Completed') }}</flux:select.option>
                <flux:select.option value="cancelled">{{ __('Cancelled') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="lg:col-span-2">
            <flux:select wire:model.live="filter" aria-label="{{ __('Filter by staff deployment') }}">
                <flux:select.option value="all">{{ __('All Staff') }}</flux:select.option>
                <flux:select.option value="unassigned">{{ __('Unassigned') }}</flux:select.option>
                <flux:select.option value="assigned">{{ __('Assigned') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="lg:col-span-2">
            <flux:select wire:model.live="serviceFilter" aria-label="{{ __('Filter by service') }}">
                <flux:select.option value="all">{{ __('All Services') }}</flux:select.option>
                @foreach ($this->services as $service)
                    <flux:select.option :value="$service->id">{{ $service->service_name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="lg:col-span-2">
            <flux:input
                wire:model.live="dateFilter"
                type="date"
                aria-label="{{ __('Filter by date') }}"
            />
        </div>
    </div>

    {{-- Appointments Table Card --}}
    <div class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead>
                    <tr class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                        <th scope="col" class="whitespace-nowrap py-3.5 pl-5 pr-3">{{ __('Inquiry #') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Client') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Email & Phone') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Service / Inquiry') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Schedule') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Status') }}</th>
                        <th scope="col" class="min-w-[230px] px-3 py-3.5">{{ __('Deploy Staff') }}</th>
                        <th scope="col" class="py-3.5 pl-3 pr-5 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                    @forelse ($this->appointments as $appointment)
                        @php($staffOptions = $this->staffOptionsFor($appointment))
                        @php($serviceNames = ($appointment->services->isNotEmpty() ? $appointment->services : $appointment->inquiry?->services)?->pluck('service_name')->join(', '))

                        <tr
                            wire:key="appointment-{{ $appointment->id }}"
                            class="transition hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40"
                        >
                            <td
                                data-test="appointment-inquiry-number-{{ $appointment->id }}"
                                class="whitespace-nowrap py-3.5 pl-5 pr-3 font-mono text-xs font-bold text-zinc-700 dark:text-zinc-300"
                            >
                                {{ $appointment->inquiry_id ? '#'.$appointment->inquiry_id : '—' }}
                            </td>

                            <td class="px-3 py-3.5">
                                <p class="font-semibold text-zinc-900 dark:text-white">
                                    {{ $appointment->client?->name ?? __('Unknown Client') }}
                                </p>
                                @if ($appointment->inquiry?->city)
                                    <p class="max-w-[200px] truncate text-xs font-medium text-zinc-600 dark:text-zinc-300">
                                        {{ $appointment->inquiry->city }}
                                    </p>
                                @elseif ($appointment->client?->address)
                                    <p class="max-w-[200px] truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $appointment->client->address }}
                                    </p>
                                @endif
                            </td>

                            <td class="px-3 py-3.5 text-xs text-zinc-600 dark:text-zinc-300">
                                <p>{{ $appointment->client?->email ?? '—' }}</p>
                                <p class="mt-0.5 text-zinc-500 dark:text-zinc-400">{{ $appointment->client?->phone ?? '—' }}</p>
                            </td>

                            <td class="max-w-[220px] px-3 py-3.5">
                                <p class="text-xs font-medium text-zinc-800 dark:text-zinc-200">
                                    {{ $serviceNames ?: __('General Inquiry') }}
                                </p>
                                @if ($appointment->inquiry?->job_description)
                                    <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $appointment->inquiry->job_description }}
                                    </p>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 text-xs">
                                <p class="font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $appointment->scheduled_date?->format('F j, Y') ?? __('Date Pending') }}
                                </p>
                                <p class="mt-0.5 text-zinc-500 dark:text-zinc-400">
                                    {{ $this->formatTimeRange($appointment) }}
                                </p>
                                @if ($appointment->status === 'unassigned')
                                    @if ($appointment->inquiry?->first_date_choice)
                                        <p class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                                            {{ __('Requested: :date (:pref)', [
                                                'date' => $appointment->inquiry->first_date_choice->format('M j, Y'),
                                                'pref' => ucfirst($appointment->inquiry->preferred_time ?? 'anytime'),
                                            ]) }}
                                        </p>
                                    @endif

                                    @if ($appointment->needsDateFollowUp())
                                        <span
                                            data-test="needs-followup-badge-{{ $appointment->id }}"
                                            class="mt-1 inline-flex items-center gap-1 rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800 dark:bg-rose-950/70 dark:text-rose-200"
                                        >
                                            <flux:icon.exclamation-triangle class="size-3" />
                                            @if ($appointment->date_reminder_count > 0)
                                                {{ __('Needs Follow-up · No reply since reminder') }}
                                            @else
                                                {{ __('Needs Follow-up · Waiting :time', ['time' => $appointment->waitingDurationLabel()]) }}
                                            @endif
                                        </span>
                                    @elseif ($appointment->date_reminder_sent_at !== null)
                                        <span
                                            data-test="date-reminder-status-{{ $appointment->id }}"
                                            class="mt-1 inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200"
                                        >
                                            <flux:icon.check-circle class="size-3" />
                                            {{ __('Reminded :date (:countx)', [
                                                'date' => $appointment->date_reminder_sent_at->format('M j, g:i A'),
                                                'count' => $appointment->date_reminder_count,
                                            ]) }}
                                        </span>
                                    @else
                                        <span
                                            data-test="awaiting-client-badge-{{ $appointment->id }}"
                                            class="mt-1 inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200"
                                        >
                                            <flux:icon.clock class="size-3" />
                                            {{ __('Awaiting client · :time', ['time' => $appointment->waitingDurationLabel()]) }}
                                        </span>
                                    @endif

                                    @if ($appointment->needsDateFollowUp() && $appointment->date_reminder_sent_at !== null)
                                        <p
                                            data-test="date-reminder-status-{{ $appointment->id }}"
                                            class="mt-0.5 text-[10px] text-zinc-500 dark:text-zinc-400"
                                        >
                                            {{ __('Last reminded :date (:countx)', [
                                                'date' => $appointment->date_reminder_sent_at->format('M j, g:i A'),
                                                'count' => $appointment->date_reminder_count,
                                            ]) }}
                                        </p>
                                    @endif
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $this->statusPillClasses($appointment->status) }}">
                                    {{ ucfirst($appointment->status) }}
                                </span>
                            </td>

                            <td class="px-3 py-3.5">
                                @if ($appointment->status === 'unassigned')
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <button
                                            type="button"
                                            wire:click="openManualAssignModal({{ $appointment->id }})"
                                            data-test="manual-assign-button-{{ $appointment->id }}"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-[#FFE000] px-2.5 py-1.5 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
                                        >
                                            <flux:icon.user-plus class="size-3.5" />
                                            <span>{{ __('Assign Staff & Date') }}</span>
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="sendDateSelectionReminder({{ $appointment->id }})"
                                            data-test="send-reminder-button-{{ $appointment->id }}"
                                            @class([
                                                'inline-flex cursor-pointer items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition',
                                                'border-rose-300 bg-rose-50 text-rose-800 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200' => $appointment->needsDateFollowUp(),
                                                'border-zinc-300 bg-white text-zinc-800 hover:border-zinc-950 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200' => ! $appointment->needsDateFollowUp(),
                                            ])
                                            title="{{ __('Send Date-Selection Reminder Email') }}"
                                        >
                                            <flux:icon.envelope class="size-3.5" />
                                            <span>
                                                @if ($appointment->date_reminder_count > 0)
                                                    {{ __('Remind (:countx)', ['count' => $appointment->date_reminder_count]) }}
                                                @else
                                                    {{ __('Remind') }}
                                                @endif
                                            </span>
                                        </button>
                                    </div>
                                @else
                                    <flux:select
                                        size="sm"
                                        wire:key="staff-select-{{ $appointment->id }}-{{ $appointment->user_id ?? 'unassigned' }}-{{ $appointment->status }}-{{ $skillWarningDismissCount }}"
                                        wire:change="assignStaff({{ $appointment->id }}, $event.target.value)"
                                        wire:loading.attr="disabled"
                                        wire:target="assignStaff,updateStatus"
                                        aria-label="{{ __('Assign staff for appointment #:id', ['id' => $appointment->id]) }}"
                                    >
                                        <flux:select.option value="" :selected="$appointment->user_id === null">
                                            {{ __('Unassigned') }}
                                        </flux:select.option>

                                        @foreach ($staffOptions as $staff)
                                            <flux:select.option
                                                :value="$staff->id"
                                                :selected="$appointment->user_id === $staff->id"
                                            >
                                                {{ $staff->name }}
                                            </flux:select.option>
                                        @endforeach
                                    </flux:select>
                                @endif
                            </td>

                            <td class="whitespace-nowrap py-3.5 pl-3 pr-5 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <flux:button
                                        wire:click="viewAppointment({{ $appointment->id }})"
                                        data-test="view-appointment-{{ $appointment->id }}"
                                        variant="ghost"
                                        size="sm"
                                        icon="eye"
                                        aria-label="{{ __('View appointment details') }}"
                                    />

                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button
                                            variant="ghost"
                                            size="sm"
                                            icon="ellipsis-vertical"
                                            aria-label="{{ __('Appointment actions') }}"
                                        />

                                        <flux:menu>
                                            <flux:menu.item
                                                icon="user-plus"
                                                wire:click="openManualAssignModal({{ $appointment->id }})"
                                            >
                                                {{ $appointment->status === 'unassigned' ? __('Manually Assign Staff & Date') : __('Edit / Override Assignment') }}
                                            </flux:menu.item>

                                            @if ($appointment->status === 'unassigned')
                                                <flux:menu.item
                                                    icon="envelope"
                                                    wire:click="sendDateSelectionReminder({{ $appointment->id }})"
                                                >
                                                    {{ __('Send Date-Selection Reminder Email') }}
                                                </flux:menu.item>
                                            @endif

                                            <flux:menu.separator />

                                            <flux:menu.item
                                                icon="arrow-path"
                                                wire:click="updateStatus({{ $appointment->id }}, 'ongoing')"
                                                :disabled="$appointment->status === 'ongoing'"
                                            >
                                                {{ __('Mark as Ongoing') }}
                                            </flux:menu.item>

                                            <flux:menu.item
                                                icon="document-text"
                                                wire:click="updateStatus({{ $appointment->id }}, 'quoted')"
                                                :disabled="$appointment->status === 'quoted'"
                                            >
                                                {{ __('Mark as Quoted') }}
                                            </flux:menu.item>

                                            <flux:menu.item
                                                icon="check-circle"
                                                wire:click="updateStatus({{ $appointment->id }}, 'completed')"
                                                :disabled="$appointment->status === 'completed'"
                                            >
                                                {{ __('Mark as Completed') }}
                                            </flux:menu.item>

                                            <flux:menu.item
                                                icon="x-circle"
                                                variant="danger"
                                                wire:click="updateStatus({{ $appointment->id }}, 'cancelled')"
                                                wire:confirm="{{ __('Are you sure you want to cancel this appointment?') }}"
                                                :disabled="$appointment->status === 'cancelled'"
                                            >
                                                {{ __('Cancel Appointment') }}
                                            </flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">
                                    {{ __('No appointments match your current filters.') }}
                                </p>
                                @if ($search !== '' || $filter !== 'all' || $statusFilter !== 'all' || $serviceFilter !== 'all' || $dateFilter !== '')
                                    <flux:button wire:click="clearFilters" size="sm" variant="ghost" class="mt-2">
                                        {{ __('Reset filters') }}
                                    </flux:button>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Table Footer & Pagination --}}
        <div class="flex flex-col items-center justify-between gap-3 border-t border-zinc-100 px-5 py-4 sm:flex-row dark:border-zinc-800">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                @if ($this->appointments->total() > 0)
                    {{ __('Showing :from - :to of :total appointments', [
                        'from' => $this->appointments->firstItem(),
                        'to' => $this->appointments->lastItem(),
                        'total' => $this->appointments->total(),
                    ]) }}
                @else
                    {{ __('Showing 0 appointments') }}
                @endif
            </p>

            @if ($this->appointments->hasPages())
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        wire:click="previousPage"
                        @disabled($this->appointments->onFirstPage())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Previous page') }}"
                    >
                        <flux:icon.chevron-left class="size-4" />
                    </button>

                    @for ($page = 1; $page <= $this->appointments->lastPage(); $page++)
                        <button
                            type="button"
                            wire:key="page-{{ $page }}"
                            wire:click="gotoPage({{ $page }})"
                            @class([
                                'flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition',
                                'bg-[#FFE000] text-zinc-950 shadow-xs' => $page === $this->appointments->currentPage(),
                                'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => $page !== $this->appointments->currentPage(),
                            ])
                        >
                            {{ $page }}
                        </button>
                    @endfor

                    <button
                        type="button"
                        wire:click="nextPage"
                        @disabled(! $this->appointments->hasMorePages())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Next page') }}"
                    >
                        <flux:icon.chevron-right class="size-4" />
                    </button>
                </div>
            @endif
        </div>
    </div>

    {{-- Appointment Details Modal --}}
    <flux:modal wire:model="showDetailsModal" scroll="body" class="w-full max-w-xl p-6">
        @if ($this->viewingAppointment)
            @php($viewed = $this->viewingAppointment)
            @php($viewedServices = $viewed->services->isNotEmpty() ? $viewed->services : ($viewed->inquiry?->services ?? collect()))

            <div class="space-y-4">
                <div class="pr-8">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <flux:heading size="lg">
                            {{ __('Appointment Details') }}
                        </flux:heading>

                        <span class="inline-flex items-center rounded-full px-3 py-0.5 text-xs font-semibold {{ $this->statusPillClasses($viewed->status) }}">
                            {{ ucfirst($viewed->status) }}
                        </span>

                        @if ($viewed->inquiry)
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $this->statusPillClasses($viewed->inquiry->status) }}">
                                {{ __('Inquiry: :status', ['status' => ucfirst($viewed->inquiry->status)]) }}
                            </span>
                        @endif
                    </div>

                    <flux:text class="mt-1 text-sm">
                        @if ($viewed->inquiry_id)
                            <span class="font-semibold text-zinc-700 dark:text-zinc-200">{{ __('Inquiry #:id', ['id' => $viewed->inquiry_id]) }}</span>
                            &bull;
                        @endif
                        <span class="font-semibold text-zinc-700 dark:text-zinc-200">{{ __('Appointment #:id', ['id' => $viewed->id]) }}</span>
                        &mdash;
                        {{ $viewed->scheduled_date?->format('l, F j, Y') ?? __('Date Pending') }} &bull; {{ $this->formatTimeRange($viewed) }}
                    </flux:text>
                </div>

                <div class="grid grid-cols-1 gap-3 rounded-xl bg-zinc-50 p-4 text-sm sm:grid-cols-2 dark:bg-zinc-800/60">
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Client') }}</p>
                        <p class="font-semibold text-zinc-900 dark:text-white">{{ $viewed->client?->name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Phone') }}</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewed->client?->phone ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Email') }}</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewed->client?->email ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Deployed Staff') }}</p>
                        <p class="font-semibold text-zinc-900 dark:text-white">
                            {{ $viewed->assignedStaff?->name ?? __('Unassigned') }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('City / Municipality') }}</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewed->inquiry?->city ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Address') }}</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewed->client?->address ?? '—' }}</p>
                    </div>
                </div>

                @if ($viewed->inquiry)
                    <div class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                            {{ __('Services Covered') }}
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse ($viewedServices as $service)
                                <span class="rounded-full bg-[#FFE000]/30 px-2.5 py-0.5 text-xs font-medium text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]">
                                    {{ $service->service_name }}
                                </span>
                            @empty
                                <span class="text-xs text-zinc-500">—</span>
                            @endforelse
                        </div>

                        <p class="pt-2 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                            {{ __('Job Description') }}
                        </p>
                        <p class="rounded-xl border border-zinc-200 p-3 text-sm text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">
                            {{ $viewed->inquiry->job_description }}
                        </p>
                    </div>
                @endif

                {{-- Internal Inquiry Notes (Staff & Admin) --}}
                <div class="space-y-3 border-t border-zinc-100 pt-3 dark:border-zinc-800" data-test="admin-inquiry-notes-section">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Internal Inquiry Notes') }}
                    </p>

                    <div class="max-h-48 space-y-2 overflow-y-auto pr-1">
                        @forelse ($viewed->notes as $note)
                            <div
                                wire:key="admin-appointment-note-{{ $note->id }}"
                                class="rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-3 text-xs dark:border-zinc-700/80 dark:bg-zinc-800/60"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-bold text-zinc-900 dark:text-white">
                                            {{ $note->author?->name ?? __('Team Member') }}
                                        </span>
                                        <span class="rounded-full bg-zinc-200/80 px-2 py-0.5 text-[10px] font-semibold uppercase text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200">
                                            {{ ucfirst($note->author?->role ?? 'staff') }}
                                        </span>
                                    </div>
                                    <span class="text-[11px] text-zinc-400">
                                        {{ $note->created_at?->format('M j, Y g:i A') }}
                                    </span>
                                </div>
                                <p class="mt-1.5 whitespace-pre-line leading-relaxed text-zinc-700 dark:text-zinc-300">
                                    {{ $note->note }}
                                </p>
                            </div>
                        @empty
                            <p class="rounded-xl border border-dashed border-zinc-200 p-3 text-center text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                                {{ __('No staff or admin notes recorded yet.') }}
                            </p>
                        @endforelse
                    </div>

                    <form wire:submit="addAdminNote" class="space-y-2">
                        <flux:textarea
                            wire:model="adminNote"
                            rows="2"
                            data-test="admin-note-input"
                            :placeholder="__('Add an internal admin note...')"
                        />
                        <flux:error name="adminNote" />

                        <div class="flex justify-end">
                            <flux:button type="submit" size="sm" variant="ghost" icon="plus" data-test="save-admin-note-button">
                                {{ __('Add Note') }}
                            </flux:button>
                        </div>
                    </form>
                </div>

                @if ($viewed->status === 'unassigned')
                    <div
                        data-test="details-followup-status"
                        class="space-y-3 rounded-xl border border-orange-200 bg-orange-50/70 p-3.5 dark:border-orange-900/60 dark:bg-orange-950/30"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-bold uppercase tracking-wider text-orange-900 dark:text-orange-200">
                                {{ __('Client Date Selection Status') }}
                            </span>
                            @if ($viewed->needsDateFollowUp())
                                <span class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-bold text-rose-800 dark:bg-rose-950/70 dark:text-rose-200">
                                    <flux:icon.exclamation-triangle class="size-3.5" />
                                    {{ __('Needs Follow-up (24h+)') }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900 dark:bg-amber-950/70 dark:text-amber-200">
                                    <flux:icon.clock class="size-3.5" />
                                    {{ __('Awaiting client · :time', ['time' => $viewed->waitingDurationLabel()]) }}
                                </span>
                            @endif
                        </div>

                        <div class="space-y-1 text-xs text-zinc-700 dark:text-zinc-300">
                            <p>
                                <strong>{{ __('Waiting since:') }}</strong>
                                {{ $viewed->created_at?->format('M j, Y g:i A') ?? '—' }}
                                ({{ $viewed->waitingDurationLabel() }})
                            </p>
                            @if ($viewed->inquiry?->first_date_choice)
                                <p>
                                    <strong>{{ __('Original Request:') }}</strong>
                                    {{ $viewed->inquiry->first_date_choice->format('D, M j, Y') }}
                                    @if ($viewed->inquiry->second_date_choice)
                                        / {{ $viewed->inquiry->second_date_choice->format('D, M j, Y') }}
                                    @endif
                                    ({{ ucfirst($viewed->inquiry->preferred_time ?? 'anytime') }})
                                </p>
                            @endif
                            <p>
                                <strong>{{ __('Follow-up Reminders:') }}</strong>
                                @if ($viewed->date_reminder_sent_at !== null)
                                    {{ __('Last reminded :date (:countx sent)', [
                                        'date' => $viewed->date_reminder_sent_at->format('M j, Y g:i A'),
                                        'count' => $viewed->date_reminder_count,
                                    ]) }}
                                @else
                                    {{ __('No follow-up reminder sent yet') }}
                                @endif
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-0.5">
                            <button
                                type="button"
                                wire:click="openManualAssignModal({{ $viewed->id }})"
                                data-test="modal-manual-assign-button"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-[#FFE000] px-3.5 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
                            >
                                <flux:icon.user-plus class="size-4" />
                                <span>{{ __('Manually Assign Staff & Date') }}</span>
                            </button>

                            <button
                                type="button"
                                wire:click="sendDateSelectionReminder({{ $viewed->id }})"
                                data-test="modal-send-reminder-button"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3.5 py-2 text-xs font-semibold text-zinc-800 transition hover:border-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                            >
                                <flux:icon.envelope class="size-4" />
                                <span>
                                    {{ $viewed->date_reminder_count > 0 ? __('Send Reminder Again') : __('Send Date-Selection Reminder Email') }}
                                </span>
                            </button>
                        </div>
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button
                            wire:click="updateStatus({{ $viewed->id }}, 'ongoing')"
                            icon="arrow-path"
                            size="sm"
                            variant="filled"
                            :disabled="$viewed->status === 'ongoing'"
                        >
                            {{ __('Ongoing') }}
                        </flux:button>

                        <flux:button
                            wire:click="updateStatus({{ $viewed->id }}, 'quoted')"
                            icon="document-text"
                            size="sm"
                            variant="filled"
                            :disabled="$viewed->status === 'quoted'"
                        >
                            {{ __('Quoted') }}
                        </flux:button>

                        <flux:button
                            wire:click="updateStatus({{ $viewed->id }}, 'completed')"
                            icon="check-circle"
                            size="sm"
                            variant="filled"
                            :disabled="$viewed->status === 'completed'"
                        >
                            {{ __('Completed') }}
                        </flux:button>

                        <flux:button
                            wire:click="updateStatus({{ $viewed->id }}, 'cancelled')"
                            wire:confirm="{{ __('Are you sure you want to cancel this appointment?') }}"
                            icon="x-circle"
                            size="sm"
                            variant="danger"
                            :disabled="$viewed->status === 'cancelled'"
                        >
                            {{ __('Cancel') }}
                        </flux:button>
                    </div>

                    <flux:button wire:click="$set('showDetailsModal', false)" variant="primary">
                        {{ __('Close') }}
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Manual Assign / Dispatcher Override Modal --}}
    <flux:modal wire:model="showAssignModal" scroll="body" class="w-full max-w-lg p-6 sm:p-7">
        @if ($this->assigningAppointment)
            <div class="space-y-4">
                <div class="pr-8">
                    <flux:heading size="lg">
                        {{ $this->assigningAppointment->status === 'unassigned' ? __('Manually Assign Staff & Date') : __('Assign or Override Schedule') }}
                    </flux:heading>
                    <flux:text class="mt-1 text-sm">
                        {{ __('Choose the staff member, date, and arrival window for :client.', ['client' => $this->assigningAppointment->client?->name ?? __('this client')]) }}
                    </flux:text>
                </div>

                <form wire:submit="saveManualAssignment" class="space-y-4">
                    <flux:field>
                        <flux:label>{{ __('Staff Member*') }}</flux:label>
                        <flux:select wire:model.live="assignStaffId" data-test="assign-staff-select">
                            <flux:select.option value="">{{ __('Select available staff...') }}</flux:select.option>
                            @foreach ($this->availableStaff as $staff)
                                <flux:select.option :value="$staff->id">
                                    {{ $staff->name }}
                                    @if ($staff->services->isNotEmpty())
                                        ({{ $staff->services->pluck('service_name')->join(', ') }})
                                    @endif
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="assignStaffId" />
                    </flux:field>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:input
                            wire:model.live="assignDate"
                            :label="__('Visit Date*')"
                            type="date"
                            required
                            data-test="assign-date-input"
                        />

                        <flux:field>
                            <flux:label>{{ __('Arrival Window*') }}</flux:label>
                            <flux:select wire:model.live="assignPeriod" data-test="assign-period-select">
                                <flux:select.option value="morning">{{ __('Morning (8:00 AM – 12:00 PM)') }}</flux:select.option>
                                <flux:select.option value="afternoon">{{ __('Afternoon (1:00 PM – 5:00 PM)') }}</flux:select.option>
                            </flux:select>
                            <flux:error name="assignPeriod" />
                        </flux:field>
                    </div>

                    @if ($assignMissingSkills !== [])
                        <div
                            data-test="assign-missing-skills-notice"
                            class="flex items-start gap-2.5 rounded-xl border border-orange-300 bg-orange-50 p-3.5 text-xs text-orange-950 dark:border-orange-900/60 dark:bg-orange-950/40 dark:text-orange-100"
                        >
                            <flux:icon.exclamation-triangle class="mt-0.5 size-4 shrink-0 text-orange-600 dark:text-orange-400" />
                            <div>
                                <p class="font-bold">
                                    {{ __('Selected staff lacks required skill(s):') }}
                                </p>
                                <p class="mt-0.5">
                                    {{ implode(', ', $assignMissingSkills) }} — {{ __('you will be asked to confirm before saving.') }}
                                </p>
                            </div>
                        </div>
                    @endif

                    @if ($overrideConflictCount >= 1 || $overrideVehicleExceeds)
                        <div
                            data-test="dispatcher-override-warning"
                            class="space-y-2.5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100"
                        >
                            @if ($overrideConflictCount >= 1)
                                <div class="flex items-start gap-2.5">
                                    <flux:icon.exclamation-triangle class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-[#FFE000]" />
                                    <div>
                                        <p class="font-bold">
                                            {{ __('This staff member already has :count visit(s) in this window. Confirm override?', ['count' => $overrideConflictCount]) }}
                                        </p>
                                        @if ($overrideConflictCities !== [])
                                            <p class="mt-0.5 text-[11px] text-amber-800 dark:text-amber-200">
                                                {{ __('Existing visit city:') }} {{ implode(', ', $overrideConflictCities) }}
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            @if ($overrideVehicleExceeds)
                                <div class="space-y-2" data-test="vehicle-override-warning">
                                    <div class="flex items-start gap-2.5">
                                        <flux:icon.truck class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-[#FFE000]" />
                                        <div>
                                            <p class="font-bold">
                                                {{ __('Vehicle capacity reached: assigning this visit requires :after of :max available vehicle(s) in this arrival window. Confirm override?', [
                                                    'after' => $overrideVehiclesAfter,
                                                    'max' => $overrideMaxVehicles,
                                                ]) }}
                                            </p>
                                            <p class="mt-0.5 text-[11px] text-amber-800 dark:text-amber-200">
                                                {{ __('Instead of overriding, you can remind the client to choose another day/time because all staff are busy on this schedule.') }}
                                            </p>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        wire:click="sendStaffBusyReminderFromAssignModal"
                                        wire:loading.attr="disabled"
                                        data-test="assign-remind-staff-busy-button"
                                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-amber-400 bg-white px-3 py-1.5 text-xs font-bold text-amber-950 shadow-2xs transition hover:bg-amber-100 disabled:opacity-50 dark:border-amber-700 dark:bg-zinc-900 dark:text-amber-100 dark:hover:bg-amber-900/50"
                                    >
                                        <flux:icon.envelope class="size-3.5" />
                                        <span>{{ __('Remind Client to Choose Another Day/Time') }}</span>
                                    </button>
                                </div>
                            @endif

                            <label class="flex cursor-pointer items-center gap-2 pt-1 font-semibold">
                                <input
                                    type="checkbox"
                                    wire:model.live="confirmDispatcherOverride"
                                    data-test="confirm-override-checkbox"
                                    class="size-4 rounded border-amber-400 accent-[#FFE000]"
                                />
                                <span>{{ __('Yes, confirm dispatcher override and notify client') }}</span>
                            </label>

                            @error('confirmDispatcherOverride')
                                <p class="text-xs font-semibold text-red-700 dark:text-red-300">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div class="flex justify-end gap-2 pt-2">
                        <flux:button type="button" variant="ghost" wire:click="$set('showAssignModal', false)">
                            {{ __('Cancel') }}
                        </flux:button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            data-test="save-manual-assignment-button"
                            class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                        >
                            {{ ($overrideConflictCount >= 1 || $overrideVehicleExceeds) ? __('Confirm Override & Save') : __('Save Assignment') }}
                        </button>
                    </div>
                </form>
            </div>
        @endif
    </flux:modal>

    {{-- Skill Mismatch Warning Modal --}}
    <flux:modal wire:model="showSkillWarningModal" :dismissible="false" class="w-full max-w-md p-6">
        <div data-test="skill-mismatch-warning-modal" class="space-y-4">
            <div class="flex items-start gap-3 pr-6">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700 dark:bg-amber-950/70 dark:text-[#FFE000]">
                    <flux:icon.exclamation-triangle class="size-5" />
                </div>

                <div>
                    <flux:heading size="lg">
                        {{ __('Staff Missing Required Skill') }}
                    </flux:heading>
                    <flux:text class="mt-1 text-sm">
                        {{ __(':name does not hold all service specialties required for this appointment.', ['name' => $skillWarningStaffName ?: __('The selected staff member')]) }}
                    </flux:text>
                </div>
            </div>

            <div class="space-y-3 rounded-xl border border-amber-200 bg-amber-50/70 p-4 text-xs dark:border-amber-900/60 dark:bg-amber-950/30">
                <div>
                    <p class="font-bold uppercase tracking-wider text-amber-900 dark:text-amber-200">
                        {{ __('Missing Required Skill(s)') }}
                    </p>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        @foreach ($skillWarningMissingSkills as $index => $missingSkill)
                            <span
                                wire:key="missing-skill-{{ $index }}"
                                data-test="missing-skill-badge"
                                class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 font-semibold text-red-800 dark:bg-red-950/70 dark:text-red-200"
                            >
                                {{ $missingSkill }}
                            </span>
                        @endforeach
                    </div>
                </div>

                <div class="border-t border-amber-200/80 pt-2.5 dark:border-amber-900/50">
                    <p class="font-semibold text-zinc-700 dark:text-zinc-300">
                        {{ __(":name's Assigned Specialties:", ['name' => $skillWarningStaffName ?: __('Staff')]) }}
                    </p>
                    <p class="mt-0.5 text-zinc-600 dark:text-zinc-400">
                        {{ $skillWarningStaffSkills !== [] ? implode(', ', $skillWarningStaffSkills) : __('No specialties assigned') }}
                    </p>
                </div>

                @if ($skillWarningWindowConflictCount >= 1)
                    <p class="border-t border-amber-200/80 pt-2.5 font-semibold text-red-700 dark:border-amber-900/50 dark:text-red-300">
                        {{ __('Note: :name also already has :count visit(s) in this arrival window.', ['name' => $skillWarningStaffName, 'count' => $skillWarningWindowConflictCount]) }}
                    </p>
                @endif
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <flux:button
                    type="button"
                    variant="ghost"
                    wire:click="cancelSkillWarning"
                    data-test="cancel-skill-warning-button"
                >
                    {{ __('Cancel') }}
                </flux:button>

                <button
                    type="button"
                    wire:click="confirmSkillMismatchAssignment"
                    wire:loading.attr="disabled"
                    data-test="confirm-skill-warning-button"
                    class="cursor-pointer rounded-xl bg-[#FFE000] px-4 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                >
                    {{ __('Assign Anyway') }}
                </button>
            </div>
        </div>
    </flux:modal>

    {{-- Admin No Available Vehicles Warning Modal --}}
    <flux:modal wire:model="showVehicleAlertModal" scroll="body" class="w-full max-w-2xl p-6 sm:p-7">
        <div data-test="admin-vehicle-alert-modal" class="space-y-5">
            <div class="flex items-start gap-3 pr-6">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700 dark:bg-red-950/70 dark:text-red-300">
                    <flux:icon.truck class="size-5" />
                </div>
                <div>
                    <flux:heading size="lg">{{ __('No Available Vehicles Warning') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        {{ __('All company vehicles are booked for the date(s) and arrival window(s) below. You can remind waiting clients to choose another day or time because all staff are busy on that schedule.') }}
                    </flux:text>
                </div>
            </div>

            @if ($this->vehicleAlerts['full_windows'] !== [])
                <div class="max-h-[55vh] space-y-3 overflow-y-auto pr-1">
                    @foreach ($this->vehicleAlerts['full_windows'] as $alertWindow)
                        <div
                            wire:key="vehicle-alert-{{ $alertWindow['date'] }}-{{ $alertWindow['period'] }}"
                            class="rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 dark:border-zinc-800 dark:bg-zinc-800/40"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-sm font-bold text-zinc-950 dark:text-white">
                                        {{ $alertWindow['formatted_date'] }}
                                    </p>
                                    <p class="text-xs text-zinc-600 dark:text-zinc-400">
                                        {{ $alertWindow['window_label'] }}
                                    </p>
                                </div>
                                <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2.5 py-1 text-xs font-bold text-red-800 dark:bg-red-950/70 dark:text-red-200">
                                    <flux:icon.exclamation-triangle class="size-3.5" />
                                    {{ __(':used / :max vehicles — Full', ['used' => $alertWindow['vehicles_used'], 'max' => $alertWindow['max_vehicles']]) }}
                                </span>
                            </div>

                            @if ($alertWindow['affected_appointments'] !== [])
                                <div class="mt-3 space-y-2 border-t border-zinc-200/80 pt-3 dark:border-zinc-700/80">
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                        {{ __('Waiting Unassigned Booking(s) Requesting This Window') }}
                                    </p>

                                    @foreach ($alertWindow['affected_appointments'] as $item)
                                        @php($alreadyReminded = $item['date_reminder_count'] > 0)
                                        <div
                                            wire:key="vehicle-alert-item-{{ $alertWindow['date'] }}-{{ $alertWindow['period'] }}-{{ $item['appointment_id'] }}"
                                            class="flex flex-col justify-between gap-3 rounded-lg border border-amber-200 bg-white p-3 sm:flex-row sm:items-center dark:border-amber-900/50 dark:bg-zinc-900"
                                        >
                                            <div class="min-w-0 space-y-0.5 text-xs">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="font-bold text-zinc-950 dark:text-white">{{ $item['client_name'] }}</span>
                                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-900 dark:bg-amber-950/70 dark:text-amber-200">
                                                        {{ $item['choice_label'] }}
                                                    </span>
                                                    @if ($item['needs_follow_up'])
                                                        <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800 dark:bg-rose-950/70 dark:text-rose-200">
                                                            {{ __('Needs Follow-up') }}
                                                        </span>
                                                    @endif
                                                    @if ($item['city'] !== '')
                                                        <span class="text-zinc-500 dark:text-zinc-400">&bull; {{ $item['city'] }}</span>
                                                    @endif
                                                </div>
                                                <p class="truncate text-zinc-700 dark:text-zinc-300">{{ $item['services'] }}</p>
                                                @if ($item['client_email'] !== '')
                                                    <p class="truncate text-[11px] text-zinc-500 dark:text-zinc-400">{{ $item['client_email'] }}</p>
                                                @endif
                                                <p class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                                    @if ($item['date_reminder_sent_at_formatted'] !== null)
                                                        <span class="font-semibold text-emerald-700 dark:text-emerald-400">
                                                            {{ __('Reminded :date (:countx)', [
                                                                'date' => $item['date_reminder_sent_at_formatted'],
                                                                'count' => $item['date_reminder_count'],
                                                            ]) }}
                                                        </span>
                                                        &bull;
                                                    @endif
                                                    {{ __('Waiting :time', ['time' => $item['waiting_label']]) }}
                                                </p>
                                            </div>

                                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                                <button
                                                    type="button"
                                                    wire:click="sendStaffBusyReminder({{ $item['appointment_id'] }}, '{{ $alertWindow['date'] }}', '{{ $alertWindow['period'] }}')"
                                                    wire:loading.attr="disabled"
                                                    data-test="alert-remind-client-button-{{ $item['appointment_id'] }}"
                                                    @class([
                                                        'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold shadow-2xs transition disabled:opacity-50',
                                                        'bg-emerald-100 text-emerald-900 hover:bg-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-200' => $alreadyReminded && ! $item['needs_follow_up'],
                                                        'bg-[#FFE000] text-zinc-950 hover:bg-[#F2D200]' => ! $alreadyReminded || $item['needs_follow_up'],
                                                    ])
                                                >
                                                    @if ($alreadyReminded && ! $item['needs_follow_up'])
                                                        <flux:icon.check-circle class="size-3.5" />
                                                        <span>{{ __('Reminder Sent (:countx)', ['count' => $item['date_reminder_count']]) }}</span>
                                                    @elseif ($alreadyReminded)
                                                        <flux:icon.envelope class="size-3.5" />
                                                        <span>{{ __('Remind Again (:countx)', ['count' => $item['date_reminder_count']]) }}</span>
                                                    @else
                                                        <flux:icon.envelope class="size-3.5" />
                                                        <span>{{ __('Remind Client (Staff Busy)') }}</span>
                                                    @endif
                                                </button>

                                                <button
                                                    type="button"
                                                    wire:click="openManualAssignFromAlert({{ $item['appointment_id'] }})"
                                                    data-test="alert-override-button-{{ $item['appointment_id'] }}"
                                                    class="inline-flex cursor-pointer items-center rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs font-semibold text-zinc-700 transition hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                                                >
                                                    {{ __('Override') }}
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <p class="mt-2.5 border-t border-zinc-200/80 pt-2.5 text-xs text-zinc-500 dark:border-zinc-700/80 dark:text-zinc-400">
                                    {{ __('At maximum fleet capacity — no unassigned bookings are currently waiting for this window.') }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-200">
                    {{ __('All upcoming arrival windows currently have available company vehicles.') }}
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                <flux:button
                    type="button"
                    variant="subtle"
                    wire:click="openVehicleCapacityFromAlert"
                    data-test="alert-adjust-vehicles-button"
                >
                    {{ __('Adjust Company Vehicles') }}
                </flux:button>

                <flux:button
                    type="button"
                    variant="ghost"
                    wire:click="$set('showVehicleAlertModal', false)"
                    data-test="close-vehicle-alert-modal"
                >
                    {{ __('Close') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Company Vehicle Capacity Settings Modal --}}
    <flux:modal wire:model="showVehicleModal" class="w-full max-w-md p-6">
        <div data-test="vehicle-capacity-modal" class="space-y-4">
            <div class="flex items-start gap-3 pr-6">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                    <flux:icon.truck class="size-5" />
                </div>
                <div>
                    <flux:heading size="lg">{{ __('Company Vehicle Capacity') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        {{ __('Set how many company vehicles are available per arrival window (Morning / Afternoon). Same-city paired visits and split specialists on the same inquiry share 1 vehicle.') }}
                    </flux:text>
                </div>
            </div>

            <form wire:submit="saveVehicleCapacity" class="space-y-4">
                <flux:input
                    wire:model="vehicleCapacityInput"
                    :label="__('Available Vehicles per Arrival Window*')"
                    type="number"
                    min="1"
                    max="50"
                    required
                    data-test="vehicle-capacity-input"
                />

                <div class="flex justify-end gap-2 pt-1">
                    <flux:button type="button" variant="ghost" wire:click="$set('showVehicleModal', false)">
                        {{ __('Cancel') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        data-test="save-vehicle-capacity-button"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Save Capacity') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>
</div>
