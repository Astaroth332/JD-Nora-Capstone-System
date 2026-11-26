<?php

use App\Models\Product;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to login from product management', function () {
    get(route('products'))
        ->assertRedirect(route('login'));
});

test('non-admin staff are blocked with 403 from accessing product management and calling create or update actions', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $service = Service::factory()->create(['service_name' => 'Solar Installation']);
    $product = Product::factory()->create([
        'product_name' => 'Original Panel',
        'service_id' => $service->id,
    ]);

    actingAs($staff)
        ->get(route('products'))
        ->assertForbidden();

    actingAs($staff);

    Livewire::test('pages::products')
        ->assertForbidden();

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $createComponent = Livewire::test('pages::products');

    actingAs($staff);

    $createComponent
        ->set('product_name', 'Unauthorized Item')
        ->set('brand', 'NoBrand')
        ->set('service_id', (string) $service->id)
        ->set('unit_price', '500')
        ->set('is_active', '1')
        ->call('createProduct')
        ->assertForbidden();

    actingAs($admin);

    $updateComponent = Livewire::test('pages::products');

    actingAs($staff);

    $updateComponent
        ->set('editingProductId', $product->id)
        ->set('product_name', 'Hijacked Item')
        ->call('updateProduct')
        ->assertForbidden();

    expect(Product::where('product_name', 'Unauthorized Item')->exists())->toBeFalse();
    expect($product->fresh()->product_name)->toBe('Original Panel');
});

test('admin can view products with service and linked suppliers, search, and filter by service and status', function () {
    $admin = User::factory()->admin()->create();
    $solarService = Service::factory()->create(['service_name' => 'Solar Installation']);
    $plumbingService = Service::factory()->create(['service_name' => 'Plumbing & Piping Systems']);

    $solarSupplier = Supplier::factory()->create([
        'supplier_name' => 'SunPower Rizal Trading',
        'service_id' => $solarService->id,
    ]);
    $plumbingSupplier = Supplier::factory()->create([
        'supplier_name' => 'Morong Pipe Depot',
        'service_id' => $plumbingService->id,
    ]);

    $solarProduct = Product::factory()->create([
        'product_name' => '550W Monocrystalline Solar Panel',
        'brand' => 'JA Solar',
        'service_id' => $solarService->id,
        'unit_price' => 12500.50,
        'is_active' => true,
    ]);
    $solarProduct->suppliers()->sync([$solarSupplier->id]);

    $inactivePipe = Product::factory()->inactive()->create([
        'product_name' => 'PVC Drain Pipe 4in',
        'brand' => 'Moldex',
        'service_id' => $plumbingService->id,
        'unit_price' => 420.00,
    ]);
    $inactivePipe->suppliers()->sync([$plumbingSupplier->id]);

    actingAs($admin)
        ->get(route('products'))
        ->assertOk()
        ->assertSee('Product Management')
        ->assertSee('550W Monocrystalline Solar Panel')
        ->assertSee('Solar Installation')
        ->assertSee('12,500.50')
        ->assertSee('SunPower Rizal Trading')
        ->assertSee('PVC Drain Pipe 4in')
        ->assertSee('Plumbing & Piping Systems');

    expect($solarProduct->service->is($solarService))->toBeTrue();
    expect($solarService->products()->pluck('id')->all())->toContain($solarProduct->id);

    $component = Livewire::test('pages::products');

    expect($component->instance()->stats)->toBe([
        'total' => 2,
        'active' => 1,
        'inactive' => 1,
    ]);

    $component
        ->set('statusFilter', 'active')
        ->assertSee('550W Monocrystalline Solar Panel')
        ->assertDontSee('PVC Drain Pipe 4in')
        ->set('statusFilter', 'inactive')
        ->assertSee('PVC Drain Pipe 4in')
        ->assertDontSee('550W Monocrystalline Solar Panel')
        ->set('statusFilter', 'all')
        ->set('serviceFilter', (string) $solarService->id)
        ->assertSee('550W Monocrystalline Solar Panel')
        ->assertDontSee('PVC Drain Pipe 4in')
        ->call('clearFilters')
        // Search by linked supplier name
        ->set('search', 'Morong Pipe Depot')
        ->assertSee('PVC Drain Pipe 4in')
        ->assertDontSee('550W Monocrystalline Solar Panel')
        // Search by service name
        ->set('search', 'Solar Installation')
        ->assertSee('550W Monocrystalline Solar Panel')
        ->assertDontSee('PVC Drain Pipe 4in')
        // Search by brand
        ->set('search', 'Moldex')
        ->assertSee('PVC Drain Pipe 4in')
        ->assertDontSee('550W Monocrystalline Solar Panel');
});

test('admin can create a product with service_id, uploaded image, and multiple suppliers', function () {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $civilService = Service::factory()->create(['service_name' => 'General Contracting & Civil Works']);
    $supplierOne = Supplier::factory()->create(['supplier_name' => 'Rizal Steel Works', 'service_id' => $civilService->id]);
    $supplierTwo = Supplier::factory()->general()->create(['supplier_name' => 'Calabarzon Multi-Supply']);

    actingAs($admin);

    $image = UploadedFile::fake()->image('steel-bar.jpg', 300, 300);

    $component = Livewire::test('pages::products')
        ->call('openAddModal')
        ->assertSet('showAddModal', true)
        ->assertSet('is_active', '1')
        ->set('product_name', 'Deformed Steel Bar 12mm')
        ->set('brand', 'Pag-asa Steel')
        ->set('service_id', (string) $civilService->id)
        ->set('unit_price', '285.75')
        ->set('is_active', '1')
        ->set('image', $image)
        ->set('selectedSupplierIds', [(string) $supplierOne->id, (string) $supplierTwo->id])
        ->call('createProduct')
        ->assertHasNoErrors()
        ->assertSet('showAddModal', false);

    $product = Product::query()->with(['service', 'suppliers'])->where('product_name', 'Deformed Steel Bar 12mm')->first();

    expect($product)->not->toBeNull();
    expect($product->brand)->toBe('Pag-asa Steel');
    expect($product->service_id)->toBe($civilService->id);
    expect($product->service->service_name)->toBe('General Contracting & Civil Works');
    expect((string) $product->unit_price)->toBe('285.75');
    expect($product->is_active)->toBeTrue();
    expect($product->img_path)->not->toBeNull();
    Storage::disk('public')->assertExists($product->img_path);

    $linkedIds = $product->suppliers->pluck('id')->sort()->values()->all();
    expect($linkedIds)->toBe(collect([$supplierOne->id, $supplierTwo->id])->sort()->values()->all());
    expect($product->suppliers->first()->pivot->created_at)->not->toBeNull();

    expect($component->instance()->stats)->toBe([
        'total' => 1,
        'active' => 1,
        'inactive' => 0,
    ]);
});

test('admin can update product details, service_id, replace image, toggle is_active, and sync suppliers from the edit modal', function () {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $electricalService = Service::factory()->create(['service_name' => 'Electrical Services']);
    $solarService = Service::factory()->create(['service_name' => 'Solar Installation']);

    $supplierA = Supplier::factory()->create(['supplier_name' => 'Alpha Electrical', 'service_id' => $electricalService->id]);
    $supplierB = Supplier::factory()->create(['supplier_name' => 'Beta Electrical', 'service_id' => $electricalService->id]);
    $supplierC = Supplier::factory()->general()->create(['supplier_name' => 'Gamma Multi-Supply']);

    $initialPath = UploadedFile::fake()->image('old-breaker.jpg')->store('products', 'public');

    $product = Product::factory()->create([
        'product_name' => 'Circuit Breaker 30A',
        'brand' => 'Schneider',
        'service_id' => $electricalService->id,
        'img_path' => $initialPath,
        'unit_price' => 650.00,
        'is_active' => true,
    ]);
    $product->suppliers()->sync([$supplierA->id, $supplierB->id]);

    actingAs($admin);

    $replacementImage = UploadedFile::fake()->image('new-breaker.png', 300, 300);

    $component = Livewire::test('pages::products')
        ->call('openEditModal', $product->id)
        ->assertSet('showEditModal', true)
        ->assertSet('product_name', 'Circuit Breaker 30A')
        ->assertSet('service_id', (string) $electricalService->id)
        ->assertSet('is_active', '1')
        ->set('product_name', 'DC Solar Breaker 60A')
        ->set('service_id', (string) $solarService->id)
        ->set('unit_price', '920.50')
        ->set('is_active', '0')
        ->set('image', $replacementImage)
        ->set('selectedSupplierIds', [(string) $supplierA->id, (string) $supplierC->id])
        ->call('updateProduct')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $product->refresh();
    $product->load(['service', 'suppliers']);

    expect($product->product_name)->toBe('DC Solar Breaker 60A');
    expect($product->service_id)->toBe($solarService->id);
    expect((string) $product->unit_price)->toBe('920.50');
    expect($product->is_active)->toBeFalse();
    expect($product->img_path)->not->toBe($initialPath);

    Storage::disk('public')->assertMissing($initialPath);
    Storage::disk('public')->assertExists($product->img_path);

    $syncedIds = $product->suppliers->pluck('id')->sort()->values()->all();
    expect($syncedIds)->toBe(collect([$supplierA->id, $supplierC->id])->sort()->values()->all());

    expect($component->instance()->stats)->toBe([
        'total' => 1,
        'active' => 0,
        'inactive' => 1,
    ]);
});

test('validation rejects missing required fields, missing or invalid service_id, negative unit price, and invalid supplier ids', function () {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->create();

    actingAs($admin);

    Livewire::test('pages::products')
        ->call('openAddModal')
        ->set('product_name', '')
        ->set('brand', '')
        ->set('service_id', '')
        ->set('unit_price', '-25.50')
        ->set('selectedSupplierIds', [999999])
        ->call('createProduct')
        ->assertHasErrors([
            'product_name' => 'required',
            'brand' => 'required',
            'service_id' => 'required',
            'unit_price' => 'min',
            'selectedSupplierIds.0' => 'exists',
        ]);

    expect(Product::count())->toBe(1);

    Livewire::test('pages::products')
        ->call('openEditModal', $product->id)
        ->set('product_name', '')
        ->set('service_id', '999999')
        ->set('unit_price', '-1')
        ->set('selectedSupplierIds', [888888])
        ->call('updateProduct')
        ->assertHasErrors([
            'product_name' => 'required',
            'service_id' => 'exists',
            'unit_price' => 'min',
            'selectedSupplierIds.0' => 'exists',
        ]);
});
