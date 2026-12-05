<?php

use App\Models\Appointment;
use App\Models\InquiryNote;
use App\Services\BookingNotificationService;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Task Management')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';

    public string $dateFilter = '';

    public ?int $viewingAppointmentId = null;

    public bool $showDetailsModal = false;

    public string $newNote = '';

    public bool $showCancelModal = false;

    public ?int $cancellingAppointmentId = null;

    public string $cancellationReason = '';

    public function mount(): void
    {
        Gate::authorize('manage-staff-tasks');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDateFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'dateFilter']);
        $this->resetPage();
    }

    /**
     * @return array{total: int, pending: int, ongoing: int, quoted: int, completed: int, cancelled: int}
     */
    #[Computed]
    public function stats(): array
    {
        $counts = Appointment::query()
            ->where('user_id', Auth::id())
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'ongoing' THEN 1 ELSE 0 END) as ongoing")
            ->selectRaw("SUM(CASE WHEN status = 'quoted' THEN 1 ELSE 0 END) as quoted")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->first();

        return [
            'total' => (int) ($counts?->total ?? 0),
            'pending' => (int) ($counts?->pending ?? 0),
            'ongoing' => (int) ($counts?->ongoing ?? 0),
            'quoted' => (int) ($counts?->quoted ?? 0),
            'completed' => (int) ($counts?->completed ?? 0),
            'cancelled' => (int) ($counts?->cancelled ?? 0),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, Appointment>
     */
    #[Computed]
    public function tasks(): LengthAwarePaginator
    {
        return Appointment::query()
            ->where('user_id', Auth::id())
            ->with(['client', 'inquiry.services', 'services'])
            ->withCount('notes')
            ->when($this->statusFilter !== 'all', fn ($query) => $query->where('status', $this->statusFilter))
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
                        ->orWhereHas('services', fn ($serviceQuery) => $serviceQuery->where('service_name', 'like', $term))
                        ->orWhereHas('inquiry', function ($inquiryQuery) use ($term): void {
                            $inquiryQuery
                                ->where('job_description', 'like', $term)
                                ->orWhere('city', 'like', $term)
                                ->orWhereHas('services', fn ($serviceQuery) => $serviceQuery->where('service_name', 'like', $term));
                        });
                });
            })
            ->orderByRaw("CASE status WHEN 'ongoing' THEN 0 WHEN 'pending' THEN 1 WHEN 'quoted' THEN 2 WHEN 'completed' THEN 3 ELSE 4 END")
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->orderByDesc('id')
            ->paginate(10);
    }

    #[Computed]
    public function viewingTask(): ?Appointment
    {
        if ($this->viewingAppointmentId === null) {
            return null;
        }

        return Appointment::query()
            ->where('user_id', Auth::id())
            ->with(['client', 'inquiry.services', 'services', 'notes.author'])
            ->find($this->viewingAppointmentId);
    }

    #[Computed]
    public function cancellingTask(): ?Appointment
    {
        if ($this->cancellingAppointmentId === null) {
            return null;
        }

        return Appointment::query()
            ->where('user_id', Auth::id())
            ->with(['client', 'inquiry.services', 'services'])
            ->find($this->cancellingAppointmentId);
    }

    public function viewTask(int $appointmentId): void
    {
        Gate::authorize('manage-staff-tasks');

        $appointment = $this->findOwnedAppointmentOrAbort($appointmentId);

        $this->resetValidation();
        $this->newNote = '';
        $this->viewingAppointmentId = $appointment->id;
        unset($this->viewingTask);
        $this->showDetailsModal = true;
    }

    public function updateTaskStatus(
        int $appointmentId,
        string $status,
        ?BookingNotificationService $notificationService = null,
    ): void {
        Gate::authorize('manage-staff-tasks');

        $notificationService ??= app(BookingNotificationService::class);
        $appointment = $this->findOwnedAppointmentOrAbort($appointmentId);

        if (! in_array($status, ['quoted', 'completed'], true)) {
            Flux::toast(
                variant: 'danger',
                text: __('Invalid status transition selected.'),
            );

            return;
        }

        $allowed = match ($status) {
            'quoted' => $appointment->status === 'ongoing',
            'completed' => in_array($appointment->status, ['ongoing', 'quoted'], true),
        };

        if (! $allowed) {
            Flux::toast(
                variant: 'warning',
                text: __('This visit must be dispatched as Ongoing by Admin before you can update its status.'),
            );

            return;
        }

        DB::transaction(function () use ($appointment, $status): void {
            $appointment->update(['status' => $status]);
            $appointment->inquiry?->syncStatusFromAppointments();
        });

        $refreshed = $appointment->fresh(['client', 'inquiry.services', 'services', 'assignedStaff']);
        $staff = Auth::user();

        if ($refreshed !== null && $staff !== null) {
            $notificationService->notifyStaffUpdatedStatus($refreshed, $staff, $status);
        }

        unset($this->tasks, $this->stats, $this->viewingTask);

        Flux::toast(
            variant: 'success',
            text: $status === 'quoted'
                ? __('Visit marked as quoted. Admin and client have been notified.')
                : __('Visit marked as completed. Admin and client have been notified.'),
        );
    }

    public function openCancelModal(int $appointmentId): void
    {
        Gate::authorize('manage-staff-tasks');

        $appointment = $this->findOwnedAppointmentOrAbort($appointmentId);

        if (! in_array($appointment->status, ['ongoing', 'quoted'], true)) {
            Flux::toast(
                variant: 'warning',
                text: __('Only dispatched (Ongoing or Quoted) visits can be cancelled by staff.'),
            );

            return;
        }

        $this->resetValidation();
        $this->cancellationReason = '';
        $this->cancellingAppointmentId = $appointment->id;
        unset($this->cancellingTask);
        $this->showDetailsModal = false;
        $this->showCancelModal = true;
    }

    public function confirmCancelTask(?BookingNotificationService $notificationService = null): void
    {
        Gate::authorize('manage-staff-tasks');

        $notificationService ??= app(BookingNotificationService::class);

        if ($this->cancellingAppointmentId === null) {
            return;
        }

        $appointment = $this->findOwnedAppointmentOrAbort($this->cancellingAppointmentId);

        if (! in_array($appointment->status, ['ongoing', 'quoted'], true)) {
            $this->showCancelModal = false;

            Flux::toast(
                variant: 'warning',
                text: __('This visit can no longer be cancelled.'),
            );

            return;
        }

        $validated = $this->validate([
            'cancellationReason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'cancellationReason.required' => __('Please provide a reason for cancelling this visit.'),
            'cancellationReason.min' => __('Please provide at least 5 characters explaining the cancellation.'),
        ]);

        $reason = trim($validated['cancellationReason']);
        $staff = Auth::user();

        DB::transaction(function () use ($appointment, $reason): void {
            $appointment->update(['status' => 'cancelled']);
            $appointment->inquiry?->syncStatusFromAppointments();

            if ($appointment->inquiry_id !== null) {
                InquiryNote::create([
                    'inquiry_id' => $appointment->inquiry_id,
                    'appointment_id' => $appointment->id,
                    'user_id' => Auth::id(),
                    'note' => __('[Cancellation Reason] :reason', ['reason' => $reason]),
                ]);
            }
        });

        $refreshed = $appointment->fresh(['client', 'inquiry.services', 'services', 'assignedStaff']);

        if ($refreshed !== null && $staff !== null) {
            $notificationService->notifyStaffUpdatedStatus($refreshed, $staff, 'cancelled', $reason);
        }

        $this->showCancelModal = false;
        $this->cancellingAppointmentId = null;
        $this->cancellationReason = '';
        unset($this->tasks, $this->stats, $this->viewingTask, $this->cancellingTask);

        Flux::toast(
            variant: 'success',
            text: __('Visit cancelled. Reason recorded and Admin notified.'),
        );
    }

    public function addNote(?BookingNotificationService $notificationService = null): void
    {
        Gate::authorize('manage-staff-tasks');

        $notificationService ??= app(BookingNotificationService::class);

        if ($this->viewingAppointmentId === null) {
            return;
        }

        $appointment = $this->findOwnedAppointmentOrAbort($this->viewingAppointmentId);

        $validated = $this->validate([
            'newNote' => ['required', 'string', 'min:3', 'max:1500'],
        ], [
            'newNote.required' => __('Please enter a note before sending to Admin.'),
            'newNote.min' => __('Note must be at least 3 characters.'),
        ]);

        $note = InquiryNote::create([
            'inquiry_id' => $appointment->inquiry_id,
            'appointment_id' => $appointment->id,
            'user_id' => Auth::id(),
            'note' => trim($validated['newNote']),
        ]);

        $notificationService->notifyStaffAddedNote($note);

        $this->newNote = '';
        unset($this->viewingTask, $this->tasks);

        Flux::toast(
            variant: 'success',
            text: __('Inquiry note sent to Admin.'),
        );
    }

    public function statusPillClasses(string $status): string
    {
        return match ($status) {
            'pending' => 'bg-[#FFE000] text-zinc-950',
            'confirmed' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
            'ongoing' => 'bg-sky-300/90 text-sky-950',
            'quoted' => 'bg-purple-200 text-purple-950 dark:bg-purple-950/60 dark:text-purple-200',
            'completed' => 'bg-green-300/90 text-green-950',
            'cancelled' => 'bg-red-400 text-white',
            default => 'bg-zinc-200 text-zinc-800',
        };
    }

    public function telHref(?string $phone): ?string
    {
        if (! filled($phone)) {
            return null;
        }

        $sanitized = preg_replace('/[^0-9+]/', '', (string) $phone);

        return $sanitized !== '' ? 'tel:'.$sanitized : null;
    }

    protected function findOwnedAppointmentOrAbort(int $appointmentId): Appointment
    {
        $appointment = Appointment::query()
            ->with(['client', 'inquiry.services', 'services', 'assignedStaff'])
            ->findOrFail($appointmentId);

        if ((int) $appointment->user_id !== (int) Auth::id()) {
            abort(403);
        }

        return $appointment;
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
                {{ __('Task Management') }}
            </h1>
            <p class="mt-1 max-w-xl text-sm text-zinc-900/85">
                {{ __('View your assigned site visits, call clients when nearby, update dispatched outcomes, and send field notes to Admin.') }}
            </p>
        </div>
    </div>

    {{-- KPI Stat Cards --}}
    <div class="grid grid-cols-2 gap-3.5 xl:grid-cols-4">
        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                    <flux:icon.clipboard-document-list class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Assigned to Me') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white" data-test="staff-stat-total">{{ $this->stats['total'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                {{ $this->stats['pending'] }} {{ __('scheduled / awaiting dispatch') }}
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-sky-300/90 text-sky-950">
                    <flux:icon.check-badge class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Ongoing') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white" data-test="staff-stat-ongoing">{{ $this->stats['ongoing'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs font-medium text-sky-700 dark:text-sky-400">
                {{ __('Dispatched by Admin') }}
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-purple-200 text-purple-950 dark:bg-purple-950/70 dark:text-purple-200">
                    <flux:icon.document-text class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Quoted') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white" data-test="staff-stat-quoted">{{ $this->stats['quoted'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Assessments quoted') }}
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-200/90 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-green-300/90 text-green-950">
                    <flux:icon.check-circle class="size-5" />
                </div>
                <div class="min-w-0">
                    <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Completed') }}</p>
                    <p class="mt-0.5 text-2xl font-bold text-zinc-950 dark:text-white" data-test="staff-stat-completed">{{ $this->stats['completed'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Finished visits') }}
            </p>
        </div>
    </div>

    {{-- Search & Filter Bar --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-6">
            <flux:input
                wire:model.live.debounce.300ms="search"
                :placeholder="__('Search by client name, phone, city, or service...')"
                icon="magnifying-glass"
            />
        </div>

        <div class="lg:col-span-3">
            <flux:select wire:model.live="statusFilter" aria-label="{{ __('Filter by status') }}">
                <flux:select.option value="all">{{ __('All Status') }}</flux:select.option>
                <flux:select.option value="ongoing">{{ __('Ongoing') }}</flux:select.option>
                <flux:select.option value="pending">{{ __('Pending') }}</flux:select.option>
                <flux:select.option value="quoted">{{ __('Quoted') }}</flux:select.option>
                <flux:select.option value="completed">{{ __('Completed') }}</flux:select.option>
                <flux:select.option value="cancelled">{{ __('Cancelled') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="lg:col-span-3">
            <flux:input
                wire:model.live="dateFilter"
                type="date"
                aria-label="{{ __('Filter by date') }}"
            />
        </div>
    </div>

    {{-- Assigned Tasks Table Card --}}
    <div class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead>
                    <tr class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                        <th scope="col" class="py-3.5 pl-5 pr-3">{{ __('Client & Location') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Phone') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Services / Scope') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Schedule') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Status') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Notes') }}</th>
                        <th scope="col" class="py-3.5 pl-3 pr-5 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                    @forelse ($this->tasks as $task)
                        @php($serviceNames = ($task->services->isNotEmpty() ? $task->services : $task->inquiry?->services)?->pluck('service_name')->join(', '))
                        @php($phoneHref = $this->telHref($task->client?->phone))

                        <tr
                            wire:key="staff-task-{{ $task->id }}"
                            class="transition hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40"
                        >
                            <td class="py-3.5 pl-5 pr-3">
                                <p class="font-semibold text-zinc-900 dark:text-white">
                                    {{ $task->client?->name ?? __('Unknown Client') }}
                                </p>
                                @if ($task->inquiry?->city)
                                    <p class="max-w-[200px] truncate text-xs font-medium text-zinc-600 dark:text-zinc-300">
                                        {{ $task->inquiry->city }}
                                    </p>
                                @elseif ($task->client?->address)
                                    <p class="max-w-[200px] truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $task->client->address }}
                                    </p>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 text-xs">
                                @if ($phoneHref)
                                    <a
                                        href="{{ $phoneHref }}"
                                        class="inline-flex items-center gap-1.5 font-semibold text-zinc-900 underline decoration-[#FFE000] decoration-2 underline-offset-2 transition hover:text-[#9E7D00] dark:text-zinc-100 dark:hover:text-[#FFE000]"
                                    >
                                        <flux:icon.phone class="size-3.5 text-[#D4A800]" />
                                        <span>{{ $task->client->phone }}</span>
                                    </a>
                                @else
                                    <span class="text-zinc-400">—</span>
                                @endif
                            </td>

                            <td class="max-w-[230px] px-3 py-3.5">
                                <p class="text-xs font-medium text-zinc-800 dark:text-zinc-200">
                                    {{ $serviceNames ?: __('General Inquiry') }}
                                </p>
                                @if ($task->inquiry?->job_description)
                                    <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $task->inquiry->job_description }}
                                    </p>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 text-xs">
                                <p class="font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $task->scheduled_date?->format('F j, Y') ?? __('Date Pending') }}
                                </p>
                                <p class="mt-0.5 text-zinc-500 dark:text-zinc-400">
                                    {{ $task->formattedTimeRange() }}
                                </p>
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $this->statusPillClasses($task->status) }}">
                                    {{ ucfirst($task->status) }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 text-xs text-zinc-600 dark:text-zinc-400">
                                <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-2.5 py-0.5 font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                    <flux:icon.chat-bubble-left-right class="size-3.5" />
                                    <span>{{ $task->notes_count }}</span>
                                </span>
                            </td>

                            <td class="whitespace-nowrap py-3.5 pl-3 pr-5 text-right">
                                <button
                                    type="button"
                                    wire:click="viewTask({{ $task->id }})"
                                    data-test="view-task-{{ $task->id }}"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-[#FFE000] px-3 py-1.5 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
                                >
                                    <flux:icon.eye class="size-3.5" />
                                    <span>{{ __('View & Update') }}</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">
                                    {{ __('No assigned inquiries match your current filters.') }}
                                </p>
                                @if ($search !== '' || $statusFilter !== 'all' || $dateFilter !== '')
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
                @if ($this->tasks->total() > 0)
                    {{ __('Showing :from - :to of :total assigned tasks', [
                        'from' => $this->tasks->firstItem(),
                        'to' => $this->tasks->lastItem(),
                        'total' => $this->tasks->total(),
                    ]) }}
                @else
                    {{ __('Showing 0 assigned tasks') }}
                @endif
            </p>

            @if ($this->tasks->hasPages())
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        wire:click="previousPage"
                        @disabled($this->tasks->onFirstPage())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Previous page') }}"
                    >
                        <flux:icon.chevron-left class="size-4" />
                    </button>

                    @for ($page = 1; $page <= $this->tasks->lastPage(); $page++)
                        <button
                            type="button"
                            wire:key="tasks-page-{{ $page }}"
                            wire:click="gotoPage({{ $page }})"
                            @class([
                                'flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition',
                                'bg-[#FFE000] text-zinc-950 shadow-xs' => $page === $this->tasks->currentPage(),
                                'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => $page !== $this->tasks->currentPage(),
                            ])
                        >
                            {{ $page }}
                        </button>
                    @endfor

                    <button
                        type="button"
                        wire:click="nextPage"
                        @disabled(! $this->tasks->hasMorePages())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Next page') }}"
                    >
                        <flux:icon.chevron-right class="size-4" />
                    </button>
                </div>
            @endif
        </div>
    </div>

    {{-- Task & Inquiry Details Modal --}}
    <flux:modal wire:model="showDetailsModal" scroll="body" class="w-full max-w-2xl p-6 sm:p-7">
        @if ($this->viewingTask)
            @php($viewed = $this->viewingTask)
            @php($viewedServices = $viewed->services->isNotEmpty() ? $viewed->services : ($viewed->inquiry?->services ?? collect()))
            @php($callHref = $this->telHref($viewed->client?->phone))

            <div class="space-y-5">
                <div class="pr-8">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <flux:heading size="lg">
                            {{ __('Assigned Visit Details') }}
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
                        {{ $viewed->scheduled_date?->format('l, F j, Y') ?? __('Date Pending') }} &bull; {{ $viewed->formattedTimeRange() }}
                    </flux:text>
                </div>

                {{-- Client Info & Call Action --}}
                <div class="rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/60">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Client') }}</p>
                            <p class="text-base font-bold text-zinc-900 dark:text-white">{{ $viewed->client?->name ?? '—' }}</p>
                        </div>

                        @if ($callHref)
                            <a
                                href="{{ $callHref }}"
                                data-test="call-client-link"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-[#FFE000] px-3.5 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200]"
                            >
                                <flux:icon.phone class="size-4" />
                                <span>{{ __('Call Client') }} ({{ $viewed->client->phone }})</span>
                            </a>
                        @endif
                    </div>

                    <div class="mt-3 grid grid-cols-1 gap-3 border-t border-zinc-200/80 pt-3 sm:grid-cols-2 dark:border-zinc-700/80">
                        <div>
                            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Email') }}</p>
                            <p class="text-zinc-800 dark:text-zinc-200">{{ $viewed->client?->email ?? '—' }}</p>
                        </div>
                        <div>
                            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('City / Municipality') }}</p>
                            <p class="text-zinc-800 dark:text-zinc-200">{{ $viewed->inquiry?->city ?: '—' }}</p>
                        </div>
                        <div class="sm:col-span-2">
                            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Site / Street Address') }}</p>
                            <p class="text-zinc-800 dark:text-zinc-200">{{ $viewed->client?->address ?? '—' }}</p>
                        </div>
                    </div>
                </div>

                {{-- Services & Job Description --}}
                @if ($viewed->inquiry)
                    <div class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                            {{ __('Services Covered') }}
                        </p>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse ($viewedServices as $service)
                                <span
                                    wire:key="task-modal-service-{{ $service->id }}"
                                    class="rounded-full bg-[#FFE000]/30 px-2.5 py-0.5 text-xs font-medium text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]"
                                >
                                    {{ $service->service_name }}
                                </span>
                            @empty
                                <span class="text-xs text-zinc-500">—</span>
                            @endforelse
                        </div>

                        <p class="pt-2 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                            {{ __('Job Description') }}
                        </p>
                        <p class="rounded-xl border border-zinc-200 p-3 text-sm leading-relaxed text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">
                            {{ $viewed->inquiry->job_description }}
                        </p>
                    </div>
                @endif

                {{-- Update Visit Outcome Section --}}
                <div class="space-y-2.5 rounded-xl border border-zinc-200/90 bg-zinc-50/70 p-4 dark:border-zinc-700 dark:bg-zinc-800/40">
                    <p class="text-xs font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                        {{ __('Update Visit Status') }}
                    </p>

                    @if ($viewed->status === 'pending')
                        <p data-test="awaiting-dispatch-notice" class="text-xs text-zinc-600 dark:text-zinc-400">
                            {{ __('Awaiting Admin dispatch (Ongoing). Once Admin dispatches this visit, you can mark it as Quoted, Completed, or Cancelled.') }}
                        </p>
                    @elseif (in_array($viewed->status, ['ongoing', 'quoted'], true))
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($viewed->status === 'ongoing')
                                <flux:button
                                    wire:click="updateTaskStatus({{ $viewed->id }}, 'quoted')"
                                    data-test="staff-mark-quoted-button"
                                    icon="document-text"
                                    size="sm"
                                    variant="filled"
                                >
                                    {{ __('Mark as Quoted') }}
                                </flux:button>
                            @endif

                            <flux:button
                                wire:click="updateTaskStatus({{ $viewed->id }}, 'completed')"
                                data-test="staff-mark-completed-button"
                                icon="check-circle"
                                size="sm"
                                variant="filled"
                            >
                                {{ __('Mark as Completed') }}
                            </flux:button>

                            <flux:button
                                wire:click="openCancelModal({{ $viewed->id }})"
                                data-test="staff-open-cancel-button"
                                icon="x-circle"
                                size="sm"
                                variant="danger"
                            >
                                {{ __('Cancel Visit') }}
                            </flux:button>
                        </div>
                    @else
                        <p data-test="closed-task-notice" class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('This visit is closed (:status). Contact Admin if a status correction is needed.', ['status' => ucfirst($viewed->status)]) }}
                        </p>
                    @endif
                </div>

                {{-- Internal Inquiry Notes (Sent to Admin) --}}
                <div class="space-y-3 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                            {{ __('Internal Inquiry Notes (Sent to Admin)') }}
                        </p>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Record site inspection findings, measurements, materials needed, or client updates for the office.') }}
                        </p>
                    </div>

                    <form wire:submit="addNote" class="space-y-2.5">
                        <flux:textarea
                            wire:model="newNote"
                            rows="3"
                            data-test="staff-note-input"
                            :placeholder="__('Write field findings or notes for Admin...')"
                        />
                        <flux:error name="newNote" />

                        <div class="flex justify-end">
                            <button
                                type="submit"
                                wire:loading.attr="disabled"
                                wire:target="addNote"
                                data-test="send-note-button"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-[#FFE000] px-4 py-2 text-xs font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                            >
                                <flux:icon.paper-airplane class="size-3.5" />
                                <span>{{ __('Send Note to Admin') }}</span>
                            </button>
                        </div>
                    </form>

                    <div class="max-h-56 space-y-2 overflow-y-auto pr-1">
                        @forelse ($viewed->notes as $note)
                            <div
                                wire:key="staff-task-note-{{ $note->id }}"
                                class="rounded-xl border border-zinc-200/80 bg-white p-3 text-xs dark:border-zinc-700/80 dark:bg-zinc-900"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-bold text-zinc-900 dark:text-white">
                                            {{ $note->author?->name ?? __('Team Member') }}
                                        </span>
                                        <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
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
                                {{ __('No internal notes recorded yet.') }}
                            </p>
                        @endforelse
                    </div>
                </div>

                <div class="flex justify-end border-t border-zinc-100 pt-3 dark:border-zinc-800">
                    <flux:button wire:click="$set('showDetailsModal', false)" variant="ghost">
                        {{ __('Close') }}
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    {{-- Staff Cancellation Reason Modal --}}
    <flux:modal wire:model="showCancelModal" :dismissible="false" class="w-full max-w-md p-6">
        <div data-test="staff-cancel-reason-modal" class="space-y-4">
            <div class="flex items-start gap-3 pr-6">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700 dark:bg-red-950/70 dark:text-red-300">
                    <flux:icon.exclamation-triangle class="size-5" />
                </div>
                <div>
                    <flux:heading size="lg">{{ __('Cancel Dispatched Visit') }}</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        {{ __('Provide a clear reason for cancelling :client\'s visit. This reason will be saved to inquiry notes and sent to Admin.', ['client' => $this->cancellingTask?->client?->name ?? __('this client')]) }}
                    </flux:text>
                </div>
            </div>

            <form wire:submit="confirmCancelTask" class="space-y-4">
                <div>
                    <flux:textarea
                        wire:model="cancellationReason"
                        rows="3"
                        data-test="cancellation-reason-input"
                        :label="__('Cancellation Reason*')"
                        :placeholder="__('e.g., Client was not on site after multiple phone calls, or client backed out during visit...')"
                        required
                    />
                    <flux:error name="cancellationReason" />
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <flux:button type="button" variant="ghost" wire:click="$set('showCancelModal', false)">
                        {{ __('Back') }}
                    </flux:button>
                    <flux:button
                        type="submit"
                        variant="danger"
                        wire:loading.attr="disabled"
                        data-test="confirm-staff-cancel-button"
                    >
                        {{ __('Confirm Cancellation') }}
                    </flux:button>
                </div>
            </form>
        </div>
    </flux:modal>
</div>
