<?php

use App\Models\Service;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('User Management')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleFilter = 'all';

    public string $statusFilter = 'all';

    public bool $showAddModal = false;

    public bool $showEditModal = false;

    public ?int $editingUserId = null;

    public string $fname = '';

    public string $lname = '';

    public string $email = '';

    public string $phone_number = '';

    public string $birthday = '';

    public string $address = '';

    public string $role = 'staff';

    public string $status = 'available';

    public string $is_active = '1';

    /**
     * @var array<int, int|string>
     */
    public array $selectedServiceIds = [];

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        Gate::authorize('manage-users');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'roleFilter', 'statusFilter']);
        $this->resetPage();
    }

    /**
     * Live staff summary card counts.
     *
     * @return array{total_staff: int, available: int, unavailable: int, on_leave: int}
     */
    #[Computed]
    public function stats(): array
    {
        $counts = User::query()
            ->where('role', 'staff')
            ->selectRaw('COUNT(*) as total_staff')
            ->selectRaw("SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) as available")
            ->selectRaw("SUM(CASE WHEN status = 'unavailable' THEN 1 ELSE 0 END) as unavailable")
            ->selectRaw("SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) as on_leave")
            ->first();

        return [
            'total_staff' => (int) ($counts?->total_staff ?? 0),
            'available' => (int) ($counts?->available ?? 0),
            'unavailable' => (int) ($counts?->unavailable ?? 0),
            'on_leave' => (int) ($counts?->on_leave ?? 0),
        ];
    }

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

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->with(['services' => fn ($query) => $query->orderBy('service_name')])
            ->when($this->roleFilter !== 'all', fn ($query) => $query->where('role', $this->roleFilter))
            ->when($this->statusFilter !== 'all', fn ($query) => $query->where('status', $this->statusFilter))
            ->when(trim($this->search) !== '', function ($query): void {
                $terms = preg_split('/\s+/', trim($this->search)) ?: [];

                foreach ($terms as $word) {
                    $like = '%'.$word.'%';

                    $query->where(function ($subQuery) use ($like): void {
                        $subQuery
                            ->where('fname', 'like', $like)
                            ->orWhere('lname', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone_number', 'like', $like)
                            ->orWhere('role', 'like', $like);
                    });
                }
            })
            ->orderBy('id')
            ->paginate(10);
    }

    public function openAddModal(): void
    {
        Gate::authorize('manage-users');

        $this->resetValidation();
        $this->resetForm();
        $this->showAddModal = true;
    }

    public function createUser(): void
    {
        Gate::authorize('manage-users');

        $validated = $this->validate([
            'fname' => ['required', 'string', 'max:255'],
            'lname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'phone_number' => ['required', 'string', 'max:11'],
            'birthday' => ['required', 'date', 'before:today'],
            'address' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(['admin', 'staff'])],
            'status' => ['required', Rule::in(['available', 'leave', 'unavailable'])],
            'is_active' => ['required', Rule::in(['1', '0'])],
            'selectedServiceIds' => ['array'],
            'selectedServiceIds.*' => ['integer', 'exists:services,id'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        $user = new User;
        $user->forceFill([
            'fname' => $validated['fname'],
            'lname' => $validated['lname'],
            'email' => $validated['email'],
            'phone_number' => $validated['phone_number'],
            'birthday' => $validated['birthday'],
            'address' => $validated['address'],
            'role' => $validated['role'],
            'status' => $validated['status'],
            'is_active' => $validated['is_active'] === '1',
            'password' => $validated['password'],
        ]);
        $user->save();

        $serviceIds = $validated['role'] === 'staff'
            ? array_map('intval', $validated['selectedServiceIds'] ?? [])
            : [];
        $user->services()->sync($serviceIds);

        event(new Registered($user));

        unset($this->users, $this->stats);
        $this->showAddModal = false;
        $this->resetForm();

        Flux::toast(
            variant: 'success',
            text: __('Account for :name created.', ['name' => $user->name]),
        );
    }

    public function openEditModal(int $userId): void
    {
        Gate::authorize('manage-users');

        $this->resetValidation();
        $user = User::query()->with('services')->findOrFail($userId);

        $this->editingUserId = $user->id;
        $this->fname = $user->fname;
        $this->lname = $user->lname;
        $this->email = $user->email;
        $this->phone_number = $user->phone_number;
        $this->birthday = $user->birthday
            ? Carbon::parse($user->birthday)->toDateString()
            : '';
        $this->address = $user->address;
        $this->role = $user->role;
        $this->status = $user->status;
        $this->is_active = $user->is_active ? '1' : '0';
        $this->selectedServiceIds = $user->services
            ->pluck('id')
            ->map(fn (int|string $id): string => (string) $id)
            ->all();
        $this->password = '';
        $this->password_confirmation = '';

        $this->showEditModal = true;
    }

    public function updateUser(): void
    {
        Gate::authorize('manage-users');

        $user = User::query()->findOrFail($this->editingUserId);

        $validated = $this->validate([
            'fname' => ['required', 'string', 'max:255'],
            'lname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($user->id)],
            'phone_number' => ['required', 'string', 'max:11'],
            'birthday' => ['required', 'date', 'before:today'],
            'address' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(['admin', 'staff'])],
            'status' => ['required', Rule::in(['available', 'leave', 'unavailable'])],
            'is_active' => ['required', Rule::in(['1', '0'])],
            'selectedServiceIds' => ['array'],
            'selectedServiceIds.*' => ['integer', 'exists:services,id'],
            'password' => ['nullable', 'string', Password::default(), 'confirmed'],
        ]);

        if ($user->id === Auth::id() && $validated['role'] !== 'admin') {
            $this->addError('role', __('You cannot remove your own admin role.'));

            return;
        }

        if ($user->id === Auth::id() && $validated['is_active'] !== '1') {
            $this->addError('is_active', __('You cannot deactivate your own account.'));

            return;
        }

        $attributes = [
            'fname' => $validated['fname'],
            'lname' => $validated['lname'],
            'email' => $validated['email'],
            'phone_number' => $validated['phone_number'],
            'birthday' => $validated['birthday'],
            'address' => $validated['address'],
            'role' => $validated['role'],
            'status' => $validated['status'],
            'is_active' => $validated['is_active'] === '1',
        ];

        if ($user->email !== $validated['email']) {
            $attributes['email_verified_at'] = null;
        }

        if (filled($validated['password'] ?? null)) {
            $attributes['password'] = $validated['password'];
        }

        $user->forceFill($attributes)->save();

        $serviceIds = $validated['role'] === 'staff'
            ? array_map('intval', $validated['selectedServiceIds'] ?? [])
            : [];
        $user->services()->sync($serviceIds);

        unset($this->users, $this->stats);
        $this->showEditModal = false;
        $this->resetForm();

        Flux::toast(
            variant: 'success',
            text: __('Account for :name updated.', ['name' => $user->name]),
        );
    }

    public function rolePillClasses(string $role): string
    {
        return match ($role) {
            'admin' => 'bg-[#FFE000] text-zinc-950',
            default => 'bg-sky-300/90 text-sky-950',
        };
    }

    public function statusPillClasses(string $status): string
    {
        return match ($status) {
            'available' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
            'leave' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
            'unavailable' => 'bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300',
            default => 'bg-zinc-200 text-zinc-800',
        };
    }

    public function statusDotClasses(string $status): string
    {
        return match ($status) {
            'available' => 'bg-emerald-500',
            'leave' => 'bg-amber-500',
            'unavailable' => 'bg-red-500',
            default => 'bg-zinc-500',
        };
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'available' => __('Available'),
            'leave' => __('On Leave'),
            'unavailable' => __('Unavailable'),
            default => ucfirst($status),
        };
    }

    protected function resetForm(): void
    {
        $this->editingUserId = null;
        $this->fname = '';
        $this->lname = '';
        $this->email = '';
        $this->phone_number = '';
        $this->birthday = '';
        $this->address = '';
        $this->role = 'staff';
        $this->status = 'available';
        $this->is_active = '1';
        $this->selectedServiceIds = [];
        $this->password = '';
        $this->password_confirmation = '';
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
                {{ __('User Management') }}
            </h1>
            <p class="mt-1 max-w-xl text-sm text-zinc-900/85">
                {{ __('Manage system users, their roles, and staff availability status.') }}
            </p>
        </div>
    </div>

    {{-- Search, Filters & Add New User Button --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-5">
            <flux:input
                wire:model.live.debounce.300ms="search"
                :placeholder="__('Search by name, email, phone, or role...')"
                icon="magnifying-glass"
            />
        </div>

        <div class="lg:col-span-2">
            <flux:select wire:model.live="roleFilter" aria-label="{{ __('Filter by role') }}">
                <flux:select.option value="all">{{ __('All Roles') }}</flux:select.option>
                <flux:select.option value="admin">{{ __('Admin') }}</flux:select.option>
                <flux:select.option value="staff">{{ __('Staff') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="lg:col-span-3">
            <flux:select wire:model.live="statusFilter" aria-label="{{ __('Filter by status') }}">
                <flux:select.option value="all">{{ __('All Status') }}</flux:select.option>
                <flux:select.option value="available">{{ __('Available') }}</flux:select.option>
                <flux:select.option value="leave">{{ __('On Leave') }}</flux:select.option>
                <flux:select.option value="unavailable">{{ __('Unavailable') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="lg:col-span-2">
            <button
                type="button"
                wire:click="openAddModal"
                data-test="add-user-button"
                class="inline-flex h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-lg bg-[#FFE000] px-4 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] active:bg-[#E6C700]"
            >
                <flux:icon.user-plus class="size-4 shrink-0" />
                <span>{{ __('Add New User') }}</span>
            </button>
        </div>
    </div>

    {{-- 4 Summary Stat Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                <flux:icon.users class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Total Staff Accounts') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-total-staff">
                    {{ $this->stats['total_staff'] }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                <flux:icon.check-circle class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Available') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-available">
                    {{ $this->stats['available'] }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-red-500 text-white">
                <flux:icon.no-symbol class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Unavailable') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-unavailable">
                    {{ $this->stats['unavailable'] }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                <flux:icon.clock class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('On Leave') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-on-leave">
                    {{ $this->stats['on_leave'] }}
                </p>
            </div>
        </div>
    </div>

    {{-- Users Table Card --}}
    <div class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-100 px-5 py-4 dark:border-zinc-800">
            <h2 class="text-base font-bold text-zinc-950 dark:text-white">{{ __('Users') }}</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead>
                    <tr class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                        <th scope="col" class="py-3.5 pl-5 pr-3">{{ __('Full Name') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Email Address') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Role') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Specialties') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Status') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Account') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Joined') }}</th>
                        <th scope="col" class="py-3.5 pl-3 pr-5 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                    @forelse ($this->users as $user)
                        <tr
                            wire:key="user-row-{{ $user->id }}"
                            class="transition hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40"
                        >
                            <td class="py-3.5 pl-5 pr-3">
                                <p class="font-semibold text-zinc-900 dark:text-white">{{ $user->name }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $user->phone_number }}</p>
                            </td>

                            <td class="px-3 py-3.5 text-sm text-zinc-700 dark:text-zinc-300">
                                {{ $user->email }}
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center rounded-full px-3 py-0.5 text-xs font-semibold {{ $this->rolePillClasses($user->role) }}">
                                    {{ ucfirst($user->role) }}
                                </span>
                            </td>

                            <td class="max-w-[220px] px-3 py-3.5">
                                @if ($user->role === 'staff')
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ($user->services as $service)
                                            <span
                                                wire:key="user-{{ $user->id }}-specialty-{{ $service->id }}"
                                                class="inline-flex items-center rounded-full bg-[#FFE000]/25 px-2 py-0.5 text-[11px] font-semibold text-zinc-900 dark:bg-[#FFE000]/15 dark:text-[#FFE000]"
                                            >
                                                {{ $service->service_name }}
                                            </span>
                                        @empty
                                            <span class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('No specialties') }}</span>
                                        @endforelse
                                    </div>
                                @else
                                    <span class="text-xs text-zinc-400 dark:text-zinc-500">—</span>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-0.5 text-xs font-semibold {{ $this->statusPillClasses($user->status) }}">
                                    <span class="size-1.5 rounded-full {{ $this->statusDotClasses($user->status) }}"></span>
                                    <span>{{ $this->statusLabel($user->status) }}</span>
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                @if ($user->is_active)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                                        <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                        <span>{{ __('Active') }}</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-red-100 px-3 py-0.5 text-xs font-semibold text-red-700 dark:bg-red-950/60 dark:text-red-300">
                                        <span class="size-1.5 rounded-full bg-red-500"></span>
                                        <span>{{ __('Inactive') }}</span>
                                    </span>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 text-xs text-zinc-600 dark:text-zinc-400">
                                {{ $user->created_at?->format('M j, Y g:i A') ?? '—' }}
                            </td>

                            <td class="whitespace-nowrap py-3.5 pl-3 pr-5 text-right">
                                <button
                                    type="button"
                                    wire:click="openEditModal({{ $user->id }})"
                                    data-test="edit-user-{{ $user->id }}"
                                    class="inline-flex cursor-pointer items-center justify-center rounded-lg p-2 text-[#D4A800] transition hover:bg-[#FFE000]/20 hover:text-zinc-950 dark:text-[#FFE000] dark:hover:text-white"
                                    aria-label="{{ __('Edit :name', ['name' => $user->name]) }}"
                                    title="{{ __('Edit user') }}"
                                >
                                    <flux:icon.pencil-square class="size-5" />
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">
                                    {{ __('No users match your current filters.') }}
                                </p>
                                @if ($search !== '' || $roleFilter !== 'all' || $statusFilter !== 'all')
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
                @if ($this->users->total() > 0)
                    {{ __('Showing :from - :to of :total users', [
                        'from' => $this->users->firstItem(),
                        'to' => $this->users->lastItem(),
                        'total' => $this->users->total(),
                    ]) }}
                @else
                    {{ __('Showing 0 users') }}
                @endif
            </p>

            @if ($this->users->hasPages())
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        wire:click="previousPage"
                        @disabled($this->users->onFirstPage())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Previous page') }}"
                    >
                        <flux:icon.chevron-left class="size-4" />
                    </button>

                    @for ($page = 1; $page <= $this->users->lastPage(); $page++)
                        <button
                            type="button"
                            wire:key="users-page-{{ $page }}"
                            wire:click="gotoPage({{ $page }})"
                            @class([
                                'flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition',
                                'bg-[#FFE000] text-zinc-950 shadow-xs' => $page === $this->users->currentPage(),
                                'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => $page !== $this->users->currentPage(),
                            ])
                        >
                            {{ $page }}
                        </button>
                    @endfor

                    <button
                        type="button"
                        wire:click="nextPage"
                        @disabled(! $this->users->hasMorePages())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Next page') }}"
                    >
                        <flux:icon.chevron-right class="size-4" />
                    </button>
                </div>
            @endif
        </div>
    </div>

    {{-- Add New User Modal --}}
    <flux:modal wire:model="showAddModal" scroll="body" class="w-full max-w-xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">{{ __('Add New User') }}</flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Create a new staff or admin account for JG-Nora Builders.') }}
                </flux:text>
            </div>

            <form wire:submit="createUser" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="fname" :label="__('First Name*')" type="text" required />
                    <flux:input wire:model="lname" :label="__('Last Name*')" type="text" required />
                </div>

                <flux:input wire:model="email" :label="__('Email Address*')" type="email" required />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="phone_number" :label="__('Phone Number*')" type="text" placeholder="09XXXXXXXXX" required />
                    <flux:input wire:model="birthday" :label="__('Birthday*')" type="date" required />
                </div>

                <flux:input wire:model="address" :label="__('Address*')" type="text" required />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <flux:field>
                        <flux:label>{{ __('Role*') }}</flux:label>
                        <flux:select wire:model.live="role">
                            <flux:select.option value="staff">{{ __('Staff') }}</flux:select.option>
                            <flux:select.option value="admin">{{ __('Admin') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="role" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Status*') }}</flux:label>
                        <flux:select wire:model="status">
                            <flux:select.option value="available">{{ __('Available') }}</flux:select.option>
                            <flux:select.option value="leave">{{ __('On Leave') }}</flux:select.option>
                            <flux:select.option value="unavailable">{{ __('Unavailable') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="status" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Account*') }}</flux:label>
                        <flux:select wire:model="is_active">
                            <flux:select.option value="1">{{ __('Active') }}</flux:select.option>
                            <flux:select.option value="0">{{ __('Inactive') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="is_active" />
                    </flux:field>
                </div>

                @if ($role === 'staff')
                    <div class="rounded-xl border border-zinc-200/90 bg-zinc-50/70 p-4 dark:border-zinc-700 dark:bg-zinc-800/40">
                        <label class="block text-xs font-bold uppercase tracking-wider text-zinc-700 dark:text-zinc-200">
                            {{ __('Service Specialties') }}
                        </label>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Select all services this staff member is qualified to handle.') }}
                        </p>

                        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @forelse ($this->activeServices as $service)
                                <label
                                    wire:key="add-service-{{ $service->id }}"
                                    class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs transition hover:border-[#FFE000] dark:border-zinc-700 dark:bg-zinc-900"
                                >
                                    <input
                                        type="checkbox"
                                        wire:model="selectedServiceIds"
                                        value="{{ $service->id }}"
                                        class="size-4 rounded border-zinc-300 accent-[#FFE000]"
                                    />
                                    <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $service->service_name }}</span>
                                </label>
                            @empty
                                <p class="text-xs text-zinc-500 sm:col-span-2">{{ __('No active services available.') }}</p>
                            @endforelse
                        </div>

                        @error('selectedServiceIds')
                            <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="password" :label="__('Password*')" type="password" required viewable />
                    <flux:input wire:model="password_confirmation" :label="__('Confirm Password*')" type="password" required viewable />
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showAddModal', false)">
                        {{ __('Cancel') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        data-test="save-new-user-button"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Create Account') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>

    {{-- Edit User Modal --}}
    <flux:modal wire:model="showEditModal" scroll="body" class="w-full max-w-xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">{{ __('Edit User') }}</flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Update user details, role, or availability status. Leave password blank to keep their current password.') }}
                </flux:text>
            </div>

            <form wire:submit="updateUser" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="fname" :label="__('First Name*')" type="text" required />
                    <flux:input wire:model="lname" :label="__('Last Name*')" type="text" required />
                </div>

                <flux:input wire:model="email" :label="__('Email Address*')" type="email" required />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="phone_number" :label="__('Phone Number*')" type="text" required />
                    <flux:input wire:model="birthday" :label="__('Birthday*')" type="date" required />
                </div>

                <flux:input wire:model="address" :label="__('Address*')" type="text" required />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <flux:field>
                        <flux:label>{{ __('Role*') }}</flux:label>
                        <flux:select wire:model.live="role">
                            <flux:select.option value="staff">{{ __('Staff') }}</flux:select.option>
                            <flux:select.option value="admin">{{ __('Admin') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="role" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Status*') }}</flux:label>
                        <flux:select wire:model="status">
                            <flux:select.option value="available">{{ __('Available') }}</flux:select.option>
                            <flux:select.option value="leave">{{ __('On Leave') }}</flux:select.option>
                            <flux:select.option value="unavailable">{{ __('Unavailable') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="status" />
                    </flux:field>

                    <flux:field>
                        <flux:label>{{ __('Account*') }}</flux:label>
                        <flux:select wire:model="is_active">
                            <flux:select.option value="1">{{ __('Active') }}</flux:select.option>
                            <flux:select.option value="0">{{ __('Inactive') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="is_active" />
                    </flux:field>
                </div>

                @if ($role === 'staff')
                    <div class="rounded-xl border border-zinc-200/90 bg-zinc-50/70 p-4 dark:border-zinc-700 dark:bg-zinc-800/40">
                        <label class="block text-xs font-bold uppercase tracking-wider text-zinc-700 dark:text-zinc-200">
                            {{ __('Service Specialties') }}
                        </label>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Assign one or more services this staff member can perform.') }}
                        </p>

                        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @forelse ($this->activeServices as $service)
                                <label
                                    wire:key="edit-service-{{ $service->id }}"
                                    class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs transition hover:border-[#FFE000] dark:border-zinc-700 dark:bg-zinc-900"
                                >
                                    <input
                                        type="checkbox"
                                        wire:model="selectedServiceIds"
                                        value="{{ $service->id }}"
                                        class="size-4 rounded border-zinc-300 accent-[#FFE000]"
                                    />
                                    <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $service->service_name }}</span>
                                </label>
                            @empty
                                <p class="text-xs text-zinc-500 sm:col-span-2">{{ __('No active services available.') }}</p>
                            @endforelse
                        </div>

                        @error('selectedServiceIds')
                            <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <div class="border-t border-zinc-100 pt-4 dark:border-zinc-800">
                    <p class="mb-3 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Optional: enter a new password only if you want to change it.') }}
                    </p>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:input wire:model="password" :label="__('New Password')" type="password" autocomplete="new-password" viewable />
                        <flux:input wire:model="password_confirmation" :label="__('Confirm New Password')" type="password" autocomplete="new-password" viewable />
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showEditModal', false)">
                        {{ __('Cancel') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        data-test="save-edit-user-button"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Save Changes') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>
</div>
