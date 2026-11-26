<?php

use App\Models\Product;
use App\Models\Service;
use App\Models\Supplier;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Product Management')] class extends Component
{
    use WithFileUploads, WithPagination;

    public string $search = '';

    public string $serviceFilter = 'all';

    public string $statusFilter = 'all';

    public bool $showAddModal = false;

    public bool $showEditModal = false;

    public ?int $editingProductId = null;

    public ?int $editingServiceId = null;

    public ?string $existingImgPath = null;

    public ?string $existingImageUrl = null;

    /** @var array<int, int> */
    public array $editingLinkedSupplierIds = [];

    public int $uploadIteration = 0;

    public string $product_name = '';

    public string $brand = '';

    public ?string $service_id = '';

    public string $unit_price = '';

    public string $is_active = '1';

    /** @var UploadedFile|null */
    public $image = null;

    /** @var array<int, int|string> */
    public array $selectedSupplierIds = [];

    public function mount(): void
    {
        Gate::authorize('manage-products');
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
     * Live product summary card counts.
     *
     * @return array{total: int, active: int, inactive: int}
     */
    #[Computed]
    public function stats(): array
    {
        $counts = Product::query()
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
     * Active services for Add/Edit modals, plus the currently assigned service if inactive during Edit.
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
     * Active suppliers selectable in the Add modal, plus any currently-linked inactive suppliers in the Edit modal.
     *
     * @return EloquentCollection<int, Supplier>
     */
    #[Computed]
    public function supplierOptions(): EloquentCollection
    {
        return Supplier::query()
            ->with('service')
            ->where(function ($query): void {
                $query->where('is_active', true);

                if ($this->editingLinkedSupplierIds !== []) {
                    $query->orWhereIn('id', $this->editingLinkedSupplierIds);
                }
            })
            ->orderByDesc('is_active')
            ->orderBy('supplier_name')
            ->get(['id', 'supplier_name', 'service_id', 'is_active']);
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        return Product::query()
            ->with([
                'service',
                'suppliers' => fn ($query) => $query->orderBy('supplier_name'),
            ])
            ->when($this->serviceFilter !== 'all', fn ($query) => $query->where('service_id', (int) $this->serviceFilter))
            ->when($this->statusFilter === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when(trim($this->search) !== '', function ($query): void {
                $terms = preg_split('/\s+/', trim($this->search)) ?: [];

                foreach ($terms as $word) {
                    $like = '%'.$word.'%';

                    $query->where(function ($subQuery) use ($like): void {
                        $subQuery
                            ->where('product_name', 'like', $like)
                            ->orWhere('brand', 'like', $like)
                            ->orWhereHas('service', fn ($serviceQuery) => $serviceQuery->where('service_name', 'like', $like))
                            ->orWhereHas('suppliers', fn ($supplierQuery) => $supplierQuery->where('supplier_name', 'like', $like));
                    });
                }
            })
            ->orderBy('product_name')
            ->orderBy('id')
            ->paginate(10);
    }

    public function openAddModal(): void
    {
        Gate::authorize('manage-products');

        $this->resetValidation();
        $this->resetForm();
        unset($this->supplierOptions, $this->formServices);
        $this->showAddModal = true;
    }

    public function createProduct(): void
    {
        Gate::authorize('manage-products');

        $validated = $this->validate($this->productValidationRules());

        $storedImagePath = $this->image instanceof UploadedFile
            ? $this->image->store('products', 'public')
            : null;

        $supplierIds = $this->normalizedSupplierIds($validated['selectedSupplierIds'] ?? []);

        $product = DB::transaction(function () use ($validated, $storedImagePath, $supplierIds): Product {
            $created = Product::create([
                'product_name' => $validated['product_name'],
                'brand' => $validated['brand'],
                'service_id' => (int) $validated['service_id'],
                'img_path' => $storedImagePath,
                'unit_price' => $validated['unit_price'],
                'is_active' => (bool) $validated['is_active'],
            ]);

            $created->suppliers()->sync($supplierIds);

            return $created;
        });

        unset($this->products, $this->stats, $this->filterServices, $this->formServices, $this->supplierOptions);
        $this->showAddModal = false;
        $this->resetForm();

        Flux::toast(
            variant: 'success',
            text: __('Product :name created.', ['name' => $product->product_name]),
        );
    }

    public function openEditModal(int $productId): void
    {
        Gate::authorize('manage-products');

        $this->resetValidation();
        $this->resetForm();

        $product = Product::query()
            ->with('suppliers')
            ->findOrFail($productId);

        $linkedIds = $product->suppliers->pluck('id')->map(fn (int $id): int => $id)->all();

        $this->editingProductId = $product->id;
        $this->editingServiceId = $product->service_id;
        $this->existingImgPath = $product->img_path;
        $this->existingImageUrl = $product->imageUrl();
        $this->editingLinkedSupplierIds = $linkedIds;
        $this->product_name = $product->product_name;
        $this->brand = $product->brand;
        $this->service_id = (string) $product->service_id;
        $this->unit_price = number_format((float) $product->unit_price, 2, '.', '');
        $this->is_active = $product->is_active ? '1' : '0';
        $this->selectedSupplierIds = array_map('strval', $linkedIds);

        unset($this->supplierOptions, $this->formServices);
        $this->showEditModal = true;
    }

    public function updateProduct(): void
    {
        Gate::authorize('manage-products');

        $product = Product::query()->findOrFail($this->editingProductId);

        $validated = $this->validate($this->productValidationRules());

        $oldImagePath = $product->img_path;
        $newImagePath = $this->image instanceof UploadedFile
            ? $this->image->store('products', 'public')
            : null;

        $supplierIds = $this->normalizedSupplierIds($validated['selectedSupplierIds'] ?? []);

        DB::transaction(function () use ($product, $validated, $newImagePath, $supplierIds): void {
            $attributes = [
                'product_name' => $validated['product_name'],
                'brand' => $validated['brand'],
                'service_id' => (int) $validated['service_id'],
                'unit_price' => $validated['unit_price'],
                'is_active' => (bool) $validated['is_active'],
            ];

            if ($newImagePath !== null) {
                $attributes['img_path'] = $newImagePath;
            }

            $product->update($attributes);
            $product->suppliers()->sync($supplierIds);
        });

        if (
            $newImagePath !== null
            && filled($oldImagePath)
            && ! str_starts_with($oldImagePath, 'images/')
            && ! str_starts_with($oldImagePath, 'http://')
            && ! str_starts_with($oldImagePath, 'https://')
            && Storage::disk('public')->exists($oldImagePath)
        ) {
            Storage::disk('public')->delete($oldImagePath);
        }

        unset($this->products, $this->stats, $this->filterServices, $this->formServices, $this->supplierOptions);
        $this->showEditModal = false;
        $this->resetForm();

        Flux::toast(
            variant: 'success',
            text: __('Product :name updated.', ['name' => $product->product_name]),
        );
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function productValidationRules(): array
    {
        return [
            'product_name' => ['required', 'string', 'max:255'],
            'brand' => ['required', 'string', 'max:255'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
            'selectedSupplierIds' => ['array'],
            'selectedSupplierIds.*' => ['integer', 'exists:suppliers,id'],
        ];
    }

    /**
     * @param  array<int, int|string>  $supplierIds
     * @return array<int, int>
     */
    protected function normalizedSupplierIds(array $supplierIds): array
    {
        return array_values(array_unique(array_map('intval', $supplierIds)));
    }

    protected function resetForm(): void
    {
        $this->editingProductId = null;
        $this->editingServiceId = null;
        $this->existingImgPath = null;
        $this->existingImageUrl = null;
        $this->editingLinkedSupplierIds = [];
        $this->product_name = '';
        $this->brand = '';
        $this->service_id = '';
        $this->unit_price = '';
        $this->is_active = '1';
        $this->image = null;
        $this->selectedSupplierIds = [];
        $this->uploadIteration++;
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
                {{ __('Product Management') }}
            </h1>
            <p class="mt-1 max-w-xl text-sm text-zinc-900/85">
                {{ __('Manage JG-Nora Builders construction products, service categories, pricing, linked suppliers, and active catalog status.') }}
            </p>
        </div>
    </div>

    {{-- Search, Filters & Add Product Button --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
        <div class="lg:col-span-5">
            <flux:input
                wire:model.live.debounce.300ms="search"
                :placeholder="__('Search by product, brand, service, or supplier...')"
                icon="magnifying-glass"
            />
        </div>

        <div class="lg:col-span-3">
            <flux:select wire:model.live="serviceFilter" aria-label="{{ __('Filter by service') }}">
                <flux:select.option value="all">{{ __('All Services') }}</flux:select.option>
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
                data-test="add-product-button"
                class="inline-flex h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-lg bg-[#FFE000] px-4 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] active:bg-[#E6C700]"
            >
                <flux:icon.plus class="size-4 shrink-0" />
                <span>{{ __('Add Product') }}</span>
            </button>
        </div>
    </div>

    {{-- 3 Summary Stat Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                <flux:icon.cube class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Total Products') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-total-products">
                    {{ $this->stats['total'] }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                <flux:icon.check-circle class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Active Products') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-active-products">
                    {{ $this->stats['active'] }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-4 rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-full bg-red-500 text-white">
                <flux:icon.no-symbol class="size-6" />
            </div>
            <div class="min-w-0">
                <p class="truncate text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Inactive Products') }}</p>
                <p class="mt-0.5 text-3xl font-bold text-zinc-950 dark:text-white" data-test="stat-inactive-products">
                    {{ $this->stats['inactive'] }}
                </p>
            </div>
        </div>
    </div>

    {{-- Products Table Card --}}
    <div class="overflow-hidden rounded-2xl border border-zinc-200/90 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-100 px-5 py-4 dark:border-zinc-800">
            <h2 class="text-base font-bold text-zinc-950 dark:text-white">{{ __('Products') }}</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-left text-sm dark:divide-zinc-800">
                <thead>
                    <tr class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                        <th scope="col" class="py-3.5 pl-5 pr-3">{{ __('Product') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Brand') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Service') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Unit Price') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Suppliers') }}</th>
                        <th scope="col" class="px-3 py-3.5">{{ __('Status') }}</th>
                        <th scope="col" class="py-3.5 pl-3 pr-5 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800/80">
                    @forelse ($this->products as $product)
                        @php($thumbnailUrl = $product->imageUrl())
                        <tr
                            wire:key="product-row-{{ $product->id }}"
                            class="transition hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40"
                        >
                            <td class="py-3.5 pl-5 pr-3">
                                <div class="flex items-center gap-3">
                                    @if ($thumbnailUrl)
                                        <img
                                            src="{{ $thumbnailUrl }}"
                                            alt="{{ $product->product_name }}"
                                            class="size-11 shrink-0 rounded-xl border border-zinc-200 object-cover dark:border-zinc-700"
                                        />
                                    @else
                                        <div class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-zinc-200 bg-zinc-100 text-zinc-400 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-500">
                                            <flux:icon.photo class="size-5" />
                                        </div>
                                    @endif

                                    <button
                                        type="button"
                                        wire:click="openEditModal({{ $product->id }})"
                                        data-test="view-product-{{ $product->id }}"
                                        class="cursor-pointer text-left font-semibold text-zinc-900 transition hover:text-[#B58E00] dark:text-white dark:hover:text-[#FFE000]"
                                    >
                                        {{ $product->product_name }}
                                    </button>
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 text-sm text-zinc-700 dark:text-zinc-300">
                                {{ $product->brand }}
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center rounded-full bg-zinc-100 px-3 py-0.5 text-xs font-semibold text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200">
                                    {{ $product->service?->service_name ?? '—' }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5 font-semibold text-zinc-900 dark:text-white">
                                &#8369;{{ number_format((float) $product->unit_price, 2) }}
                            </td>

                            <td class="max-w-[260px] px-3 py-3.5">
                                @if ($product->suppliers->isEmpty())
                                    <span class="text-xs text-zinc-400 dark:text-zinc-500">{{ __('None') }}</span>
                                @else
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($product->suppliers as $supplier)
                                            <span
                                                wire:key="product-{{ $product->id }}-supplier-{{ $supplier->id }}"
                                                class="inline-flex items-center rounded-full bg-[#FFE000]/25 px-2.5 py-0.5 text-xs font-semibold text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]"
                                            >
                                                {{ $supplier->supplier_name }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-3 py-3.5">
                                @if ($product->is_active)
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
                                    wire:click="openEditModal({{ $product->id }})"
                                    data-test="edit-product-{{ $product->id }}"
                                    class="inline-flex cursor-pointer items-center justify-center rounded-lg p-2 text-[#D4A800] transition hover:bg-[#FFE000]/20 hover:text-zinc-950 dark:text-[#FFE000] dark:hover:text-white"
                                    aria-label="{{ __('Edit :name', ['name' => $product->product_name]) }}"
                                    title="{{ __('View / Edit product') }}"
                                >
                                    <flux:icon.pencil-square class="size-5" />
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">
                                    {{ __('No products match your current filters.') }}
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
                @if ($this->products->total() > 0)
                    {{ __('Showing :from - :to of :total products', [
                        'from' => $this->products->firstItem(),
                        'to' => $this->products->lastItem(),
                        'total' => $this->products->total(),
                    ]) }}
                @else
                    {{ __('Showing 0 products') }}
                @endif
            </p>

            @if ($this->products->hasPages())
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        wire:click="previousPage"
                        @disabled($this->products->onFirstPage())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Previous page') }}"
                    >
                        <flux:icon.chevron-left class="size-4" />
                    </button>

                    @for ($page = 1; $page <= $this->products->lastPage(); $page++)
                        <button
                            type="button"
                            wire:key="products-page-{{ $page }}"
                            wire:click="gotoPage({{ $page }})"
                            @class([
                                'flex size-8 items-center justify-center rounded-lg text-xs font-semibold transition',
                                'bg-[#FFE000] text-zinc-950 shadow-xs' => $page === $this->products->currentPage(),
                                'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => $page !== $this->products->currentPage(),
                            ])
                        >
                            {{ $page }}
                        </button>
                    @endfor

                    <button
                        type="button"
                        wire:click="nextPage"
                        @disabled(! $this->products->hasMorePages())
                        class="flex size-8 items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        aria-label="{{ __('Next page') }}"
                    >
                        <flux:icon.chevron-right class="size-4" />
                    </button>
                </div>
            @endif
        </div>
    </div>

    {{-- Add Product Modal --}}
    <flux:modal wire:model="showAddModal" scroll="body" class="w-full max-w-2xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">{{ __('Add Product') }}</flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Add a new construction product and link it to its service and suppliers.') }}
                </flux:text>
            </div>

            <form wire:submit="createProduct" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="product_name" :label="__('Product Name*')" type="text" required />
                    <flux:input wire:model="brand" :label="__('Brand*')" type="text" required />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <flux:field>
                        <flux:label>{{ __('Service*') }}</flux:label>
                        <flux:select wire:model="service_id" required>
                            <flux:select.option value="">{{ __('Select a service...') }}</flux:select.option>
                            @foreach ($this->formServices as $serviceOption)
                                <flux:select.option :value="(string) $serviceOption->id">
                                    {{ $serviceOption->service_name }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="service_id" />
                    </flux:field>

                    <flux:input wire:model="unit_price" :label="__('Unit Price (PHP)*')" type="number" step="0.01" min="0" required />

                    <flux:field>
                        <flux:label>{{ __('Status*') }}</flux:label>
                        <flux:select wire:model="is_active">
                            <flux:select.option value="1">{{ __('Active') }}</flux:select.option>
                            <flux:select.option value="0">{{ __('Inactive') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="is_active" />
                    </flux:field>
                </div>

                {{-- Optional Product Image Upload --}}
                <div class="space-y-2">
                    <label for="add-product-image-{{ $uploadIteration }}" class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                        {{ __('Product Image (Optional, max 2MB)') }}
                    </label>

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                        @if ($image instanceof \Illuminate\Http\UploadedFile && method_exists($image, 'isPreviewable') && $image->isPreviewable())
                            <img
                                src="{{ $image->temporaryUrl() }}"
                                alt="{{ __('Image preview') }}"
                                class="size-16 shrink-0 rounded-xl border border-zinc-200 object-cover dark:border-zinc-700"
                            />
                        @else
                            <div class="flex size-16 shrink-0 items-center justify-center rounded-xl border border-dashed border-zinc-300 bg-zinc-50 text-zinc-400 dark:border-zinc-700 dark:bg-zinc-800">
                                <flux:icon.photo class="size-6" />
                            </div>
                        @endif

                        <div class="flex-1">
                            <input
                                id="add-product-image-{{ $uploadIteration }}"
                                wire:key="add-product-image-{{ $uploadIteration }}"
                                type="file"
                                wire:model="image"
                                accept="image/*"
                                class="block w-full cursor-pointer rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-700 file:mr-3 file:cursor-pointer file:rounded-md file:border-0 file:bg-[#FFE000] file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-zinc-950 hover:file:bg-[#F2D200] dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                            />
                            <p wire:loading wire:target="image" class="mt-1 text-xs text-zinc-500">
                                {{ __('Uploading preview...') }}
                            </p>
                        </div>
                    </div>

                    @error('image')
                        <p class="text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Linked Suppliers Checkbox List --}}
                <div class="space-y-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">
                            {{ __('Linked Suppliers') }}
                        </span>
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Select one or more active suppliers') }}
                        </span>
                    </div>

                    @if ($this->supplierOptions->isEmpty())
                        <p class="rounded-xl border border-dashed border-zinc-300 px-4 py-3 text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                            {{ __('No active suppliers available yet. You can link suppliers later after adding them.') }}
                        </p>
                    @else
                        <div class="grid max-h-48 grid-cols-1 gap-2 overflow-y-auto rounded-xl border border-zinc-200 bg-zinc-50/70 p-3 sm:grid-cols-2 dark:border-zinc-800 dark:bg-zinc-800/40">
                            @foreach ($this->supplierOptions as $supplier)
                                <label
                                    wire:key="add-supplier-option-{{ $supplier->id }}"
                                    class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs transition hover:border-[#FFE000] has-[:checked]:border-[#FFE000] has-[:checked]:bg-[#FFE000]/10 dark:border-zinc-700 dark:bg-zinc-900 dark:has-[:checked]:bg-[#FFE000]/15"
                                >
                                    <input
                                        type="checkbox"
                                        wire:model="selectedSupplierIds"
                                        value="{{ $supplier->id }}"
                                        class="mt-0.5 size-4 rounded border-zinc-300 accent-[#FFE000]"
                                    />
                                    <span class="min-w-0 leading-tight">
                                        <span class="block truncate font-semibold text-zinc-900 dark:text-white">
                                            {{ $supplier->supplier_name }}
                                        </span>
                                        <span class="block truncate text-[11px] text-zinc-500 dark:text-zinc-400">
                                            {{ $supplier->service?->service_name ?? __('General / Multi-Service Supplier') }}
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    @error('selectedSupplierIds')
                        <p class="text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                    @error('selectedSupplierIds.*')
                        <p class="text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showAddModal', false)">
                        {{ __('Cancel') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        data-test="save-new-product-button"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Create Product') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>

    {{-- View / Edit Product Modal --}}
    <flux:modal wire:model="showEditModal" scroll="body" class="w-full max-w-2xl p-6 sm:p-8">
        <div class="space-y-5">
            <div class="pr-8">
                <flux:heading size="lg">{{ __('View / Edit Product') }}</flux:heading>
                <flux:text class="mt-1 text-sm">
                    {{ __('Update product details, service category, image, active status, or linked suppliers.') }}
                </flux:text>
            </div>

            <form wire:submit="updateProduct" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="product_name" :label="__('Product Name*')" type="text" required />
                    <flux:input wire:model="brand" :label="__('Brand*')" type="text" required />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <flux:field>
                        <flux:label>{{ __('Service*') }}</flux:label>
                        <flux:select wire:model="service_id" required>
                            <flux:select.option value="">{{ __('Select a service...') }}</flux:select.option>
                            @foreach ($this->formServices as $serviceOption)
                                <flux:select.option :value="(string) $serviceOption->id">
                                    {{ $serviceOption->service_name }}{{ ! $serviceOption->is_active ? ' ('.__('Inactive').')' : '' }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="service_id" />
                    </flux:field>

                    <flux:input wire:model="unit_price" :label="__('Unit Price (PHP)*')" type="number" step="0.01" min="0" required />

                    <flux:field>
                        <flux:label>{{ __('Status*') }}</flux:label>
                        <flux:select wire:model="is_active">
                            <flux:select.option value="1">{{ __('Active') }}</flux:select.option>
                            <flux:select.option value="0">{{ __('Inactive') }}</flux:select.option>
                        </flux:select>
                        <flux:error name="is_active" />
                    </flux:field>
                </div>

                {{-- Current / Replacement Product Image --}}
                <div class="space-y-2">
                    <label for="edit-product-image-{{ $uploadIteration }}" class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">
                        {{ __('Product Image (Upload to replace, max 2MB)') }}
                    </label>

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                        @if ($image instanceof \Illuminate\Http\UploadedFile && method_exists($image, 'isPreviewable') && $image->isPreviewable())
                            <img
                                src="{{ $image->temporaryUrl() }}"
                                alt="{{ __('New image preview') }}"
                                class="size-16 shrink-0 rounded-xl border border-[#FFE000] object-cover"
                            />
                        @elseif ($existingImageUrl)
                            <img
                                src="{{ $existingImageUrl }}"
                                alt="{{ $product_name }}"
                                class="size-16 shrink-0 rounded-xl border border-zinc-200 object-cover dark:border-zinc-700"
                            />
                        @else
                            <div class="flex size-16 shrink-0 items-center justify-center rounded-xl border border-dashed border-zinc-300 bg-zinc-50 text-zinc-400 dark:border-zinc-700 dark:bg-zinc-800">
                                <flux:icon.photo class="size-6" />
                            </div>
                        @endif

                        <div class="flex-1">
                            <input
                                id="edit-product-image-{{ $uploadIteration }}"
                                wire:key="edit-product-image-{{ $uploadIteration }}"
                                type="file"
                                wire:model="image"
                                accept="image/*"
                                class="block w-full cursor-pointer rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-700 file:mr-3 file:cursor-pointer file:rounded-md file:border-0 file:bg-[#FFE000] file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-zinc-950 hover:file:bg-[#F2D200] dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                            />
                            <p wire:loading wire:target="image" class="mt-1 text-xs text-zinc-500">
                                {{ __('Uploading replacement preview...') }}
                            </p>
                        </div>
                    </div>

                    @error('image')
                        <p class="text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Linked Suppliers Checkbox List --}}
                <div class="space-y-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">
                            {{ __('Linked Suppliers') }}
                        </span>
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Check or uncheck to attach/detach suppliers') }}
                        </span>
                    </div>

                    @if ($this->supplierOptions->isEmpty())
                        <p class="rounded-xl border border-dashed border-zinc-300 px-4 py-3 text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                            {{ __('No active suppliers available yet.') }}
                        </p>
                    @else
                        <div class="grid max-h-48 grid-cols-1 gap-2 overflow-y-auto rounded-xl border border-zinc-200 bg-zinc-50/70 p-3 sm:grid-cols-2 dark:border-zinc-800 dark:bg-zinc-800/40">
                            @foreach ($this->supplierOptions as $supplier)
                                <label
                                    wire:key="edit-supplier-option-{{ $supplier->id }}"
                                    class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs transition hover:border-[#FFE000] has-[:checked]:border-[#FFE000] has-[:checked]:bg-[#FFE000]/10 dark:border-zinc-700 dark:bg-zinc-900 dark:has-[:checked]:bg-[#FFE000]/15"
                                >
                                    <input
                                        type="checkbox"
                                        wire:model="selectedSupplierIds"
                                        value="{{ $supplier->id }}"
                                        class="mt-0.5 size-4 rounded border-zinc-300 accent-[#FFE000]"
                                    />
                                    <span class="min-w-0 leading-tight">
                                        <span class="flex items-center gap-1.5 font-semibold text-zinc-900 dark:text-white">
                                            <span class="truncate">{{ $supplier->supplier_name }}</span>
                                            @if (! $supplier->is_active)
                                                <span class="shrink-0 rounded-full bg-red-100 px-1.5 py-0.5 text-[10px] font-semibold text-red-700 dark:bg-red-950/60 dark:text-red-300">
                                                    {{ __('Inactive') }}
                                                </span>
                                            @endif
                                        </span>
                                        <span class="block truncate text-[11px] text-zinc-500 dark:text-zinc-400">
                                            {{ $supplier->service?->service_name ?? __('General / Multi-Service Supplier') }}
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    @error('selectedSupplierIds')
                        <p class="text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                    @error('selectedSupplierIds.*')
                        <p class="text-xs font-medium text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="$set('showEditModal', false)">
                        {{ __('Cancel') }}
                    </flux:button>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        data-test="save-edit-product-button"
                        class="cursor-pointer rounded-xl bg-[#FFE000] px-5 py-2 text-sm font-bold text-zinc-950 shadow-xs transition hover:bg-[#F2D200] disabled:opacity-50"
                    >
                        {{ __('Save Changes') }}
                    </button>
                </div>
            </form>
        </div>
    </flux:modal>
</div>
