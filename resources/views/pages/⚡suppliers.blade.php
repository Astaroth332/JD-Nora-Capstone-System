<?php

use App\Models\Service;
use App\Models\Supplier;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Supplier Management')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $serviceFilter = 'all';

    public string $statusFilter = 'all';

    public bool $showAddModal = false;

    public bool $showEditModal = false;

    public ?int $editingSupplierId = null;

    public ?int $editingServiceId = null;

    public int $editingProductsCount = 0;

    public string $supplier_name = '';

    public ?string $service_id = '';

    public string $phone_number = '';

    public string $contact_person = '';

    public string $email = '';

    public string $address = '';

    public string $is_active = '1';

    public function mount(): void
    {
        Gate::authorize('manage-suppliers');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedServiceFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'serviceFilter', 'statusFilter']);
        $this->resetPage();
    }

    /**
     * Live supplier summary card counts.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    #[Computed]
    public function stats(): array
    {
        $counts = Supplier::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive')
            ->first();

        return [
            'total' => (int) ($counts?->total ?? 0),
            'active' => (int) ($counts?->active ?? 0),
            'inactive' => (int) ($counts?->inactive ?? 0),
        ];
    }

    /**
     * All services for the toolbar service filter dropdown.
     *
     * @return EloquentCollection<int, Service>
     */
    #[Computed]
    public function filterServices(): EloquentCollection
    {
        return Service::query()
            ->orderBy('service_name')
            ->get(['id', 'service_name', 'is_active']);
    }

    /**
     * Active services for Add/Edit modals, plus the currently assigned service when editing an inactive one.
     *
     * @return EloquentCollection<int, Service>
     */
    #[Computed]
    public function formServices(): EloquentCollection
    {
        return Service::query()
            ->where(function ($query): void {
                $query->where('is_active', true);

                if ($this->editingServiceId !== null) {
                    $query->orWhere('id', $this->editingServiceId);
                }
            })
            ->orderBy('service_name')
            ->get(['id', 'service_name', 'is_active']);
    }

    /**
     * @return LengthAwarePaginator<int, Supplier>
     */
    #[Computed]
    public function suppliers(): LengthAwarePaginator
    {
        return Supplier::query()
            ->with('service')
            ->withCount('products')
            ->when($this->serviceFilter === 'general', fn ($query) => $query->whereNull('service_id'))
            ->when(
                $this->serviceFilter !== 'all' && $this->serviceFilter !== 'general',
                fn ($query) => $query->where('service_id', (int) $this->serviceFilter)
            )
            ->when($this->statusFilter === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when(trim($this->search) !== '', function ($query): void {
                $terms = preg_split('/\s+/', trim($this->search)) ?: [];

                foreach ($terms as $word) {
                    $like = '%'.$word.'%';

                    $query->where(function ($subQuery) use ($like): void {
                        $subQuery
                            ->where('supplier_name', 'like', $like)
                            ->orWhere('contact_person', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone_number', 'like', $like)
                            ->orWhereHas('service', fn ($serviceQuery) => $serviceQuery->where('service_name', 'like', $like));
                    });
                }
            })
            ->orderBy('supplier_name')
            ->orderBy('id')
            ->paginate(10);
    }

    public function openAddModal(): void
    {
        Gate::authorize('manage-suppliers');

        $this->resetValidation();
        $this->resetForm();
        unset($this->formServices);
        $this->showAddModal = true;
    }

    public function createSupplier(): void
    {
        Gate::authorize('manage-suppliers');

        $validated = $this->validate($this->supplierValidationRules());

        $supplier = Supplier::create([
            'supplier_name' => $validated['supplier_name'],
            'service_id' => filled($validated['service_id'] ?? null) ? (int) $validated['service_id'] : null,
            'phone_number' => $validated['phone_number'],
            'contact_person' => filled($validated['contact_person'] ?? null) ? $validated['contact_person'] : null,
            'email' => $validated['email'],
            'address' => $validated['address'],
            'is_active' => (bool) $validated['is_active'],
        ]);

        unset($this->suppliers, $this->stats, $this->filterServices, $this->formServices);
        $this->showAddModal = false;
        $this->resetForm();

        Flux::toast(
            variant: 'success',
            text: __('Supplier :name created.', ['name' => $supplier->supplier_name]),
        );
    }

    public function openEditModal(int $supplierId): void
    {
        Gate::authorize('manage-suppliers');

        $this->resetValidation();

        $supplier = Supplier::query()
            ->withCount('products')
            ->findOrFail($supplierId);

        $this->editingSupplierId = $supplier->id;
        $this->editingServiceId = $supplier->service_id;
        $this->editingProductsCount = (int) $supplier->products_count;
        $this->supplier_name = $supplier->supplier_name;
        $this->service_id = $supplier->service_id !== null ? (string) $supplier->service_id : '';
        $this->phone_number = $supplier->phone_number;
        $this->contact_person = (string) ($supplier->contact_person ?? '');
        $this->email = $supplier->email;
        $this->address = $supplier->address;
        $this->is_active = $supplier->is_active ? '1' : '0';

        unset($this->formServices);
        $this->showEditModal = true;
    }

    public function updateSupplier(): void
    {
        Gate::authorize('manage-suppliers');

        $supplier = Supplier::query()->findOrFail($this->editingSupplierId);

        $validated = $this->validate($this->supplierValidationRules());

        $supplier->update([
            'supplier_name' => $validated['supplier_name'],
            'service_id' => filled($validated['service_id'] ?? null) ? (int) $validated['service_id'] : null,
            'phone_number' => $validated['phone_number'],
            'contact_person' => filled($validated['contact_person'] ?? null) ? $validated['contact_person'] : null,
            'email' => $validated['email'],
            'address' => $validated['address'],
            'is_active' => (bool) $validated['is_active'],
        ]);

        unset($this->suppliers, $this->stats, $this->filterServices, $this->formServices);
        $this->showEditModal = false;
        $this->resetForm();

        Flux::toast(
            variant: 'success',
            text: __('Supplier :name updated.', ['name' => $supplier->supplier_name]),
        );
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function supplierValidationRules(): array
    {
        return [
            'supplier_name' => ['required', 'string', 'max:255'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
            'phone_number' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    protected function resetForm(): void
    {
        $this->editingSupplierId = null;
        $this->editingServiceId = null;
        $this->editingProductsCount = 0;
        $this->supplier_name = '';
        $this->service_id = '';
        $this->phone_number = '';
        $this->contact_person = '';
        $this->email = '';
        $this->address = '';
        $this->is_active = '1';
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
                {{ __('Supplier Management') }}
            </h1>
            <p class="mt-1 max-w-xl text-sm text-zinc-900/85">
                {{ __('Manage JG-Nora Builders material suppliers, service specializations, contact details, and active status.') }}
            </p>
        </div>
    </div>

    {{-- Search, Filters & Add Supplier Button --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-5">
            <flux:input
                wire:model.live.debounce.300ms="search"
                :placeholder="__('Search by supplier, service, contact, email, or phone...')"
                icon="magnifying-glass"
            />
        </div>

        <div class="lg:col-span-3">
            <flux:select wire:model.live="serviceFilter" aria-label="{{ __('Filter by service') }}">
                <flux:select.option value="all">{{ __('All Services') }}</flux:select.option>
                <flux:select.option value="general">{{ __('General / Multi-Service') }}</flux:select.option>
                @foreach ($this->filterServices as $serviceOption)
                    <flux:select.option :value="(string) $serviceOption->id">{{ $serviceOption->service_name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="lg:col-span-2">
            <flux:select wire:model.live="statusFilter" aria-label="{{ __('Filter by status') }}">
                <flux:select.option value="all">{{ __('All Status') }}</flux:select.option>
                <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                <flux:select.option value="inactive">{{ __('Inactive') }}</flux:select.option>
            </flux:select>
        </div>

        <div class="lg:col-span-2">
            <button
                type="button"
                wire:click="openAddModal"
                data-test="add-supplier-button"
                class="inline-flex h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-lg bg-[#FFE000] px-4 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] active:bg-[#E6C700]"
            >
                <flux:icon.plus class="size-4 shrink-0" />
                <span>{{ __('Add Supplier') }}</span>
            </button>
        </div>
    </div>

    {{-- 3 Summary Stat Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                <flux:icon.truck class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Total Suppliers') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-total-suppliers">
                    {{ $this->stats['total'] }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                <flux:icon.check-circle class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Active Suppliers') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-active-suppliers">
                    {{ $this->stats['active'] }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-red-500 text-white">
                <flux:icon.no-symbol class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Inactive Suppliers') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-inactive-suppliers">
                    {{ $this->stats['inactive'] }}
                </p>
            </div>
        </div>
    </div>

    {{-- Suppliers Table Card --}}
    <div class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-100 px-5 py-4 dark:border-zinc-800">
            <h2 class="text-base font-bold text-zinc-950 dark:text-white">{{ __('Suppliers') }}</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead>
                    <tr class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                        <th scope="col" class="py-3.5 pl-5 pr-3">{{ __('Supplier Name') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Service') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Contact Person') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Phone Number') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Email') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Products') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Status') }}</th>
                        <th scope="col" class="py-3.5 pl-3 pr-5 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                    @forelse ($this->suppliers as $supplier)
                        <tr
                            wire:key="supplier-row-{{ $supplier->id }}"
                            class="transition hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40"
                        >
                            <td class="py-3.5 pl-5 pr-3">
                                <button
                                    type="button"
                                    wire:click="openEditModal({{ $supplier->id }})"
                                    data-test="view-supplier-{{ $supplier->id }}"
                                    class="cursor-pointer text-left font-semibold text-zinc-900 transition hover:text-[#B58E00] dark:text-white dark:hover:text-[#FFE000]"
                                >
                                    {{ $supplier->supplier_name }}
                                </button>
                                <p class="max-w-[220px] truncate text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $supplier->address }}
                                </p>
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                @if ($supplier->service)
                                    <span class="inline-flex items-center rounded-full bg-zinc-100 px-3 py-0.5 text-xs font-semibold text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200">
                                        {{ $supplier->service->service_name }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-amber-100 px-3 py-0.5 text-xs font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                                        {{ __('General / Multi-Service Supplier') }}
                                    </span>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 text-sm text-zinc-700 dark:text-zinc-300">
                                {{ $supplier->contact_person ?: '—' }}
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 text-sm text-zinc-700 dark:text-zinc-300">
                                {{ $supplier->phone_number }}
                            </td>

                            <td class="px-3 py-3.5 text-sm text-zinc-700 dark:text-zinc-300">
                                {{ $supplier->email }}
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center rounded-full bg-[#FFE000]/25 px-2.5 py-0.5 text-xs font-bold text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]">
                                    {{ $supplier->products_count }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                @if ($supplier->is_active)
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

                            <td class="whitespace-nowrap py-3.5 pl-3 pr-5 text-right">
                                <button
                                    type="button"
                                    wire:click="openEditModal({{ $supplier->id }})"
                                    data-test="edit-supplier-{{ $supplier->id }}"
                                    class="inline-flex cursor-pointer items-center justify-center rounded-lg p-2 text-[#D4A800] transition hover:bg-[#FFE000]/20 hover:text-zinc-950 dark:text-[#FFE000] dark:hover:text-white"
                                    aria-label="{{ __('Edit :name', ['name' => $supplier->supplier_name]) }}"
                                    title="{{ __('View / Edit supplier') }}"
                                >
                                    <flux:icon.pencil-square class="size-5" />
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">
                                    {{ __('No suppliers match your current filters.') }}
                                </p>
                                @if ($search !== '' || $serviceFilter !== 'all' || $statusFilter !== 'all')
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
                @if ($this->suppliers->total() > 0)
                    {{ __('Showing :from - :to of :total suppliers', [
                        'from' => $this->suppliers->firstItem(),
                        'to' => $this->suppliers->lastItem(),
                        'total' => $this->suppliers->total(),
                    ]) }}
                @else
                    {{ __('Showing 0 suppliers') }}
                @endif
            </p>

            @if ($this->suppliers->hasPages())
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        wire:click="previousPage"
                        @disabled($this->suppliers->onFirstPage())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Previous page') }}"
                    >
                        <flux:icon.chevron-left class="size-4" />
                    </button>

                    @for ($page = 1; $page <= $this->suppliers->lastPage(); $page++)
                        <button
                            type="button"
                            wire:key="suppliers-page-{{ $page }}"
                            wire:click="gotoPage({{ $page }})"
                            @class([
                                'flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition',
                                'bg-[#FFE000] text-zinc-950 shadow-xs' => $page === $this->suppliers->currentPage(),
                                'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => $page !== $this->suppliers->currentPage(),
                            ])
                        >
                            {{ $page }}
                        </button>
                    @endfor

                    <button
                        type="button"
                        wire:click="nextPage"
                        @disabled(! $this->suppliers->hasMorePages())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Next page') }}"
                    >
                        <flux:icon.chevron-right class="size-4" />
                    </button>
                </div>
            @endif
        </div>
    </div>

    {{-- Add Supplier Modal --}}
    <flux:modal wire:model="showAddModal" scroll="body" class="w-full max-w-xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">{{ __('Add Supplier') }}</flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Register a new supplier partner for JG-Nora Builders.') }}
                </flux:text>
            </div>

            <form wire:submit="createSupplier" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="supplier_name" :label="__('Supplier Name*')" type="text" required />

                    <flux:field>
                        <flux:label>{{ __('Service') }}</flux:label>
                        <flux:select wire:model="service_id">
                            <flux:select.option value="">{{ __('General / Multi-Service Supplier') }}</flux:select.option>
                            @foreach ($this->formServices as $serviceOption)
                                <flux:select.option :value="(string) $serviceOption->id">
                                    {{ $serviceOption->service_name }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="service_id" />
                    </flux:field>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="contact_person" :label="__('Contact Person')" type="text" placeholder="Optional" />
                    <flux:input wire:model="phone_number" :label="__('Phone Number*')" type="text" placeholder="09XXXXXXXXX" required />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="email" :label="__('Email Address*')" type="email" required />

                    <flux:field>
                        <flux:label>{{ __('Status*') }}</flux:label>
                        <flux:select wire:model="is_active">
                            <flux:select.option value="1">{{ __('Active') }}</flux:select.option>
                            <flux:select.option value="0">{{ __('Inactive') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="is_active" />
                    </flux:field>
                </div>

                <flux:input wire:model="address" :label="__('Address*')" type="text" required />

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showAddModal', false)">
                        {{ __('Cancel') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        data-test="save-new-supplier-button"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Create Supplier') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>

    {{-- View / Edit Supplier Modal --}}
    <flux:modal wire:model="showEditModal" scroll="body" class="w-full max-w-xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <div class="flex flex-wrap items-center gap-2.5">
                    <flux:heading size="lg">{{ __('View / Edit Supplier') }}</flux:heading>
                    <span class="inline-flex items-center rounded-full bg-[#FFE000]/25 px-2.5 py-0.5 text-xs font-bold text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]">
                        {{ trans_choice(':count linked product|:count linked products', $editingProductsCount, ['count' => $editingProductsCount]) }}
                    </span>
                </div>
                <flux:text class="mt-1 text-sm">
                    {{ __('Review or update supplier details, service specialization, and active status.') }}
                </flux:text>
            </div>

            <form wire:submit="updateSupplier" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="supplier_name" :label="__('Supplier Name*')" type="text" required />

                    <flux:field>
                        <flux:label>{{ __('Service') }}</flux:label>
                        <flux:select wire:model="service_id">
                            <flux:select.option value="">{{ __('General / Multi-Service Supplier') }}</flux:select.option>
                            @foreach ($this->formServices as $serviceOption)
                                <flux:select.option :value="(string) $serviceOption->id">
                                    {{ $serviceOption->service_name }}{{ ! $serviceOption->is_active ? ' ('.__('Inactive').')' : '' }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="service_id" />
                    </flux:field>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="contact_person" :label="__('Contact Person')" type="text" placeholder="Optional" />
                    <flux:input wire:model="phone_number" :label="__('Phone Number*')" type="text" required />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="email" :label="__('Email Address*')" type="email" required />

                    <flux:field>
                        <flux:label>{{ __('Status*') }}</flux:label>
                        <flux:select wire:model="is_active">
                            <flux:select.option value="1">{{ __('Active') }}</flux:select.option>
                            <flux:select.option value="0">{{ __('Inactive') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="is_active" />
                    </flux:field>
                </div>

                <flux:input wire:model="address" :label="__('Address*')" type="text" required />

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showEditModal', false)">
                        {{ __('Cancel') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        data-test="save-edit-supplier-button"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Save Changes') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>
</div>
