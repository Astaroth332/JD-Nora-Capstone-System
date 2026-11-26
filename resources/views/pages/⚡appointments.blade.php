<?php

use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
     * @return array{total: int, pending: int, unassigned: int, ongoing: int, completed: int, cancelled: int, assigned: int}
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
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->first();

        return [
            'total' => (int) ($counts?->total ?? 0),
            'pending' => (int) ($counts?->pending ?? 0),
            'unassigned' => (int) ($counts?->unassigned ?? 0),
            'assigned' => (int) ($counts?->assigned ?? 0),
            'ongoing' => (int) ($counts?->ongoing ?? 0),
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
            ->with(['client', 'inquiry.services', 'assignedStaff'])
            ->when($this->filter === 'unassigned', fn ($query) => $query->whereNull('user_id'))
            ->when($this->filter === 'assigned', fn ($query) => $query->whereNotNull('user_id'))
            ->when($this->statusFilter !== 'all', fn ($query) => $query->where('status', $this->statusFilter))
            ->when($this->serviceFilter !== 'all', function ($query): void {
                $query->whereHas('inquiry.services', fn ($serviceQuery) => $serviceQuery->where('services.id', (int) $this->serviceFilter));
            })
            ->when($this->dateFilter !== '', fn ($query) => $query->whereDate('scheduled_date', $this->dateFilter))
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';

                $query->where(function ($subQuery) use ($term): void {
                    $subQuery
                        ->whereHas('client', function ($clientQuery) use ($term): void {
                            $clientQuery
                                ->where('name', 'like', $term)
                                ->orWhere('email', 'like', $term)
                                ->orWhere('phone', 'like', $term);
                        })
                        ->orWhereHas('inquiry', function ($inquiryQuery) use ($term): void {
                            $inquiryQuery
                                ->where('job_description', 'like', $term)
                                ->orWhereHas('services', fn ($serviceQuery) => $serviceQuery->where('service_name', 'like', $term));
                        });
                });
            })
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
            ->map(fn (Appointment $appointment): string => $appointment->scheduled_date->toDateString())
            ->unique()
            ->values();

        if ($dates->isEmpty()) {
            return new Collection;
        }

        return Appointment::query()
            ->whereNotNull('user_id')
            ->where('status', '!=', 'cancelled')
            ->whereIn('scheduled_date', $dates)
            ->get(['id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);
    }

    #[Computed]
    public function viewingAppointment(): ?Appointment
    {
        if ($this->viewingAppointmentId === null) {
            return null;
        }

        return Appointment::query()
            ->with(['client', 'inquiry.services', 'assignedStaff'])
            ->find($this->viewingAppointmentId);
    }

    public function viewAppointment(int $appointmentId): void
    {
        Gate::authorize('manage-appointments');

        $this->viewingAppointmentId = $appointmentId;
        unset($this->viewingAppointment);
        $this->showDetailsModal = true;
    }

    /**
     * Return staff selectable for a given appointment (available & free in that time slot, plus currently assigned staff).
     *
     * @return Collection<int, User>
     */
    public function staffOptionsFor(Appointment $appointment): Collection
    {
        $appointmentDate = $appointment->scheduled_date->toDateString();

        $busyStaffIds = $this->slotAssignments
            ->filter(fn (Appointment $other): bool => $other->id !== $appointment->id
                && $other->scheduled_date->toDateString() === $appointmentDate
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

    public function assignStaff(int $appointmentId, string $staffId): void
    {
        Gate::authorize('manage-appointments');

        $appointment = Appointment::query()->with('inquiry')->findOrFail($appointmentId);

        if ($staffId === '') {
            DB::transaction(function () use ($appointment): void {
                $updates = ['user_id' => null];

                if ($appointment->status === 'ongoing') {
                    $updates['status'] = 'pending';
                }

                $appointment->update($updates);

                if ($appointment->inquiry !== null && isset($updates['status'])) {
                    $appointment->inquiry->update(['status' => 'pending']);
                }
            });

            unset($this->appointments, $this->slotAssignments, $this->stats, $this->viewingAppointment);

            Flux::toast(
                variant: 'success',
                text: __('Staff unassigned from appointment.'),
            );

            return;
        }

        $staff = User::query()->availableStaff()->find((int) $staffId);

        if (! $staff) {
            Flux::toast(
                variant: 'danger',
                text: __('Selected staff member is not available.'),
            );

            return;
        }

        $hasConflict = Appointment::query()
            ->where('id', '!=', $appointment->id)
            ->where('user_id', $staff->id)
            ->where('status', '!=', 'cancelled')
            ->whereDate('scheduled_date', $appointment->scheduled_date)
            ->where('start_time', '<', $appointment->end_time)
            ->where('end_time', '>', $appointment->start_time)
            ->exists();

        if ($hasConflict) {
            Flux::toast(
                variant: 'danger',
                text: __(':name is already deployed to another appointment in this time slot.', ['name' => $staff->name]),
            );

            return;
        }

        DB::transaction(function () use ($appointment, $staff): void {
            $updates = ['user_id' => $staff->id];

            if ($appointment->status === 'pending') {
                $updates['status'] = 'ongoing';
            }

            $appointment->update($updates);

            if ($appointment->inquiry !== null && isset($updates['status'])) {
                $appointment->inquiry->update(['status' => 'ongoing']);
            }
        });

        unset($this->appointments, $this->slotAssignments, $this->stats, $this->viewingAppointment);

        Flux::toast(
            variant: 'success',
            text: __(':name deployed to appointment.', ['name' => $staff->name]),
        );
    }

    public function updateStatus(int $appointmentId, string $status): void
    {
        Gate::authorize('manage-appointments');

        if (! in_array($status, ['ongoing', 'completed', 'cancelled'], true)) {
            Flux::toast(
                variant: 'danger',
                text: __('Invalid status selected.'),
            );

            return;
        }

        $appointment = Appointment::query()->with('inquiry')->findOrFail($appointmentId);

        DB::transaction(function () use ($appointment, $status): void {
            $appointment->update(['status' => $status]);

            if ($appointment->inquiry !== null) {
                $appointment->inquiry->update(['status' => $status]);
            }
        });

        unset($this->appointments, $this->slotAssignments, $this->stats, $this->viewingAppointment);

        Flux::toast(
            variant: 'success',
            text: match ($status) {
                'ongoing' => __('Appointment and inquiry marked as ongoing.'),
                'completed' => __('Appointment and inquiry marked as completed.'),
                'cancelled' => __('Appointment and inquiry cancelled.'),
            },
        );
    }

    public function statusPillClasses(string $status): string
    {
        return match ($status) {
            'pending' => 'bg-[#FFE000] text-zinc-950',
            'ongoing' => 'bg-sky-300/90 text-sky-950',
            'completed' => 'bg-green-300/90 text-green-950',
            'cancelled' => 'bg-red-400 text-white',
            default => 'bg-zinc-200 text-zinc-800',
        };
    }

    public function formatTimeRange(Appointment $appointment): string
    {
        $start = Carbon::parse($appointment->start_time)->format('g:i A');
        $end = Carbon::parse($appointment->end_time)->format('g:i A');

        return "{$start} – {$end}";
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

        <div class="relative flex min-h-[124px] flex-col justify-center px-6 py-6 sm:px-8">
            <h1 class="text-2xl font-bold tracking-tight text-zinc-950 sm:text-3xl">
                {{ __('Appointment Management') }}
            </h1>
            <p class="mt-1 max-w-xl text-sm text-zinc-900/85">
                {{ __('View all scheduled appointments and deploy available staff from the database.') }}
            </p>
        </div>
    </div>

    {{-- KPI Stat Cards --}}
    <div class="grid grid-cols-2 gap-3.5 sm:grid-cols-3 xl:grid-cols-5">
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
                {{ $this->stats['unassigned'] }} {{ __('awaiting staff') }}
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

        <div class="col-span-2 rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs sm:col-span-1 dark:border-zinc-800 dark:bg-zinc-900">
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
                :placeholder="__('Search by name, email, phone, or service...')"
                icon="magnifying-glass"
            />
        </div>

        <div class="lg:col-span-2">
            <flux:select wire:model.live="statusFilter" aria-label="{{ __('Filter by status') }}">
                <flux:select.option value="all">{{ __('All Status') }}</flux:select.option>
                <flux:select.option value="pending">{{ __('Pending') }}</flux:select.option>
                <flux:select.option value="ongoing">{{ __('Ongoing') }}</flux:select.option>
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
                        <th scope="col" class="py-3.5 pl-5 pr-3">{{ __('Client') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Email & Phone') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Service / Inquiry') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Schedule') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Status') }}</th>
                        <th scope="col" class="min-w-[220px] px-3 py-3.5">{{ __('Deploy Staff') }}</th>
                        <th scope="col" class="py-3.5 pl-3 pr-5 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                    @forelse ($this->appointments as $appointment)
                        @php($staffOptions = $this->staffOptionsFor($appointment))
                        @php($serviceNames = $appointment->inquiry?->services->pluck('service_name')->join(', '))

                        <tr
                            wire:key="appointment-{{ $appointment->id }}"
                            class="transition hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40"
                        >
                            <td class="py-3.5 pl-5 pr-3">
                                <p class="font-semibold text-zinc-900 dark:text-white">
                                    {{ $appointment->client?->name ?? __('Unknown Client') }}
                                </p>
                                @if ($appointment->client?->address)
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
                                    {{ $appointment->scheduled_date->format('F j, Y') }}
                                </p>
                                <p class="mt-0.5 text-zinc-500 dark:text-zinc-400">
                                    {{ $this->formatTimeRange($appointment) }}
                                </p>
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $this->statusPillClasses($appointment->status) }}">
                                    {{ ucfirst($appointment->status) }}
                                </span>
                            </td>

                            <td class="px-3 py-3.5">
                                <flux:select
                                    size="sm"
                                    wire:key="staff-select-{{ $appointment->id }}-{{ $appointment->user_id ?? 'unassigned' }}-{{ $appointment->status }}"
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
                            </td>

                            <td class="whitespace-nowrap py-3.5 pl-3 pr-5 text-right">
                                <div class="inline-flex items-center gap-1">
                                    <flux:button
                                        wire:click="viewAppointment({{ $appointment->id }})"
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
                                                icon="arrow-path"
                                                wire:click="updateStatus({{ $appointment->id }}, 'ongoing')"
                                                :disabled="$appointment->status === 'ongoing'"
                                            >
                                                {{ __('Mark as Ongoing') }}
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
                                                wire:confirm="{{ __('Are you sure you want to cancel this appointment and inquiry?') }}"
                                                :disabled="$appointment->status === 'cancelled'"
                                            >
                                                {{ __('Cancel Inquiry') }}
                                            </flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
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
    <flux:modal wire:model="showDetailsModal" class="max-w-lg">
        @if ($this->viewingAppointment)
            <div class="space-y-4">
                <div class="pr-8">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <flux:heading size="lg">
                            {{ __('Appointment Details') }}
                        </flux:heading>

                        <span class="inline-flex items-center rounded-full px-3 py-0.5 text-xs font-semibold {{ $this->statusPillClasses($this->viewingAppointment->status) }}">
                            {{ ucfirst($this->viewingAppointment->status) }}
                        </span>
                    </div>

                    <flux:text class="mt-1 text-sm">
                        {{ $this->viewingAppointment->scheduled_date->format('l, F j, Y') }} &bull; {{ $this->formatTimeRange($this->viewingAppointment) }}
                    </flux:text>
                </div>

                <div class="grid grid-cols-1 gap-3 rounded-xl bg-zinc-50 p-4 text-sm sm:grid-cols-2 dark:bg-zinc-800/60">
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Client') }}</p>
                        <p class="font-semibold text-zinc-900 dark:text-white">{{ $this->viewingAppointment->client?->name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Phone') }}</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $this->viewingAppointment->client?->phone ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Email') }}</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $this->viewingAppointment->client?->email ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Deployed Staff') }}</p>
                        <p class="font-semibold text-zinc-900 dark:text-white">
                            {{ $this->viewingAppointment->assignedStaff?->name ?? __('Unassigned') }}
                        </p>
                    </div>
                    <div class="sm:col-span-2">
                        <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Address') }}</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $this->viewingAppointment->client?->address ?? '—' }}</p>
                    </div>
                </div>

                @if ($this->viewingAppointment->inquiry)
                    <div class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                            {{ __('Services Requested') }}
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse ($this->viewingAppointment->inquiry->services as $service)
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
                            {{ $this->viewingAppointment->inquiry->job_description }}
                        </p>
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button
                            wire:click="updateStatus({{ $this->viewingAppointment->id }}, 'ongoing')"
                            icon="arrow-path"
                            size="sm"
                            variant="filled"
                            :disabled="$this->viewingAppointment->status === 'ongoing'"
                        >
                            {{ __('Ongoing') }}
                        </flux:button>

                        <flux:button
                            wire:click="updateStatus({{ $this->viewingAppointment->id }}, 'completed')"
                            icon="check-circle"
                            size="sm"
                            variant="filled"
                            :disabled="$this->viewingAppointment->status === 'completed'"
                        >
                            {{ __('Completed') }}
                        </flux:button>

                        <flux:button
                            wire:click="updateStatus({{ $this->viewingAppointment->id }}, 'cancelled')"
                            wire:confirm="{{ __('Are you sure you want to cancel this appointment and inquiry?') }}"
                            icon="x-circle"
                            size="sm"
                            variant="danger"
                            :disabled="$this->viewingAppointment->status === 'cancelled'"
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
</div>
