<?php

use App\Models\Product;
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
    $product = Product::factory()->create([
        'product_name' => 'Original Panel',
        'category' => 'Solar Panels',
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
        ->set('category', 'Hardware')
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

test('admin can view products with typed category and linked suppliers, search, and filter by category and status', function () {
    $admin = User::factory()->admin()->create();

    $solarSupplier = Supplier::factory()->create([
        'supplier_name' => 'SunPower Rizal Trading',
        'category' => 'Solar Equipment',
    ]);
    $plumbingSupplier = Supplier::factory()->create([
        'supplier_name' => 'Morong Pipe Depot',
        'category' => 'Plumbing Supply',
    ]);

    $solarProduct = Product::factory()->create([
        'product_name' => '550W Monocrystalline Solar Panel',
        'brand' => 'JA Solar',
        'category' => 'Solar Panels',
        'unit_price' => 12500.50,
        'is_active' => true,
    ]);
    $solarProduct->suppliers()->sync([$solarSupplier->id]);

    $inactivePipe = Product::factory()->inactive()->create([
        'product_name' => 'PVC Drain Pipe 4in',
        'brand' => 'Moldex',
        'category' => 'Plumbing Pipes',
        'unit_price' => 420.00,
    ]);
    $inactivePipe->suppliers()->sync([$plumbingSupplier->id]);

    actingAs($admin)
        ->get(route('products'))
        ->assertOk()
        ->assertSee('Product Management')
        ->assertSee('550W Monocrystalline Solar Panel')
        ->assertSee('Solar Panels')
        ->assertSee('12,500.50')
        ->assertSee('SunPower Rizal Trading')
        ->assertSee('PVC Drain Pipe 4in')
        ->assertSee('Plumbing Pipes');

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
        ->set('categoryFilter', 'Solar Panels')
        ->assertSee('550W Monocrystalline Solar Panel')
        ->assertDontSee('PVC Drain Pipe 4in')
        ->call('clearFilters')
        // Search by linked supplier name
        ->set('search', 'Morong Pipe Depot')
        ->assertSee('PVC Drain Pipe 4in')
        ->assertDontSee('550W Monocrystalline Solar Panel')
        // Search by category
        ->set('search', 'Solar Panels')
        ->assertSee('550W Monocrystalline Solar Panel')
        ->assertDontSee('PVC Drain Pipe 4in')
        // Search by brand
        ->set('search', 'Moldex')
        ->assertSee('PVC Drain Pipe 4in')
        ->assertDontSee('550W Monocrystalline Solar Panel');
});

test('admin can create a product with typed category, uploaded image, and multiple suppliers', function () {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $supplierOne = Supplier::factory()->create(['supplier_name' => 'Rizal Steel Works', 'category' => 'Steel & Hardware']);
    $supplierTwo = Supplier::factory()->create(['supplier_name' => 'Calabarzon Multi-Supply', 'category' => 'General Hardware']);

    actingAs($admin);

    $image = UploadedFile::fake()->image('steel-bar.jpg', 300, 300);

    $component = Livewire::test('pages::products')
        ->call('openAddModal')
        ->assertSet('showAddModal', true)
        ->assertSet('is_active', '1')
        ->set('product_name', 'Deformed Steel Bar 12mm')
        ->set('brand', 'Pag-asa Steel')
        ->set('category', 'Steel & Rebar')
        ->set('unit_price', '285.75')
        ->set('is_active', '1')
        ->set('image', $image)
        ->set('selectedSupplierIds', [(string) $supplierOne->id, (string) $supplierTwo->id])
        ->call('createProduct')
        ->assertHasNoErrors()
        ->assertSet('showAddModal', false);

    $product = Product::query()->with('suppliers')->where('product_name', 'Deformed Steel Bar 12mm')->first();

    expect($product)->not->toBeNull();
    expect($product->brand)->toBe('Pag-asa Steel');
    expect($product->category)->toBe('Steel & Rebar');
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

test('admin can update product details, category, replace image, toggle is_active, and sync suppliers from the edit modal', function () {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();

    $supplierA = Supplier::factory()->create(['supplier_name' => 'Alpha Electrical', 'category' => 'Electrical Supply']);
    $supplierB = Supplier::factory()->create(['supplier_name' => 'Beta Electrical', 'category' => 'Electrical Supply']);
    $supplierC = Supplier::factory()->create(['supplier_name' => 'Gamma Multi-Supply', 'category' => 'General Hardware']);

    $initialPath = UploadedFile::fake()->image('old-breaker.jpg')->store('products', 'public');

    $product = Product::factory()->create([
        'product_name' => 'Circuit Breaker 30A',
        'brand' => 'Schneider',
        'category' => 'Electrical',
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
        ->assertSet('category', 'Electrical')
        ->assertSet('is_active', '1')
        ->set('product_name', 'DC Solar Breaker 60A')
        ->set('category', 'Solar Protection')
        ->set('unit_price', '920.50')
        ->set('is_active', '0')
        ->set('image', $replacementImage)
        ->set('selectedSupplierIds', [(string) $supplierA->id, (string) $supplierC->id])
        ->call('updateProduct')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $product->refresh();
    $product->load('suppliers');

    expect($product->product_name)->toBe('DC Solar Breaker 60A');
    expect($product->category)->toBe('Solar Protection');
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

test('validation rejects missing required fields, missing category, negative unit price, and invalid supplier ids', function () {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->create();

    actingAs($admin);

    Livewire::test('pages::products')
        ->call('openAddModal')
        ->set('product_name', '')
        ->set('brand', '')
        ->set('category', '')
        ->set('unit_price', '-25.50')
        ->set('selectedSupplierIds', [999999])
        ->call('createProduct')
        ->assertHasErrors([
            'product_name' => 'required',
            'brand' => 'required',
            'category' => 'required',
            'unit_price' => 'min',
            'selectedSupplierIds.0' => 'exists',
        ]);

    expect(Product::count())->toBe(1);

    Livewire::test('pages::products')
        ->call('openEditModal', $product->id)
        ->set('product_name', '')
        ->set('category', '')
        ->set('unit_price', '-1')
        ->set('selectedSupplierIds', [888888])
        ->call('updateProduct')
        ->assertHasErrors([
            'product_name' => 'required',
            'category' => 'required',
            'unit_price' => 'min',
            'selectedSupplierIds.0' => 'exists',
        ]);
});
