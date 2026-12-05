<?php

use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to login from supplier management', function () {
    get(route('suppliers'))
        ->assertRedirect(route('login'));
});

test('non-admin staff are blocked with 403 from accessing supplier management and calling create or update actions', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $supplier = Supplier::factory()->create([
        'supplier_name' => 'Original Hardware',
        'category' => 'General Hardware',
    ]);

    actingAs($staff)
        ->get(route('suppliers'))
        ->assertForbidden();

    actingAs($staff);

    Livewire::test('pages::suppliers')
        ->assertForbidden();

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $createComponent = Livewire::test('pages::suppliers');

    actingAs($staff);

    $createComponent
        ->set('supplier_name', 'Unauthorized Supplier')
        ->set('category', 'Hardware')
        ->set('phone_number', '09171112222')
        ->set('email', 'unauth@example.com')
        ->set('address', 'Morong, Rizal')
        ->set('is_active', '1')
        ->call('createSupplier')
        ->assertForbidden();

    actingAs($admin);

    $updateComponent = Livewire::test('pages::suppliers');

    actingAs($staff);

    $updateComponent
        ->set('editingSupplierId', $supplier->id)
        ->set('supplier_name', 'Hijacked Name')
        ->call('updateSupplier')
        ->assertForbidden();

    expect(Supplier::where('supplier_name', 'Unauthorized Supplier')->exists())->toBeFalse();
    expect($supplier->fresh()->supplier_name)->toBe('Original Hardware');
});

test('admin can view suppliers with typed category and linked product count, search, and filter by status and category', function () {
    $admin = User::factory()->admin()->create();

    $solarSupplier = Supplier::factory()->create([
        'supplier_name' => 'SunPower Rizal Trading',
        'category' => 'Solar Equipment',
        'contact_person' => 'Elena Cruz',
        'phone_number' => '09175551111',
        'email' => 'sales@sunpowerrizal.com',
        'is_active' => true,
    ]);
    $products = Product::factory()->count(2)->create(['category' => 'Solar Panels']);
    $solarSupplier->products()->attach([$products[0]->id, $products[1]->id]);

    $generalSupplier = Supplier::factory()->create([
        'supplier_name' => 'Rizal Multi-Supply Hub',
        'category' => 'General Hardware',
        'contact_person' => 'Ana Santos',
        'phone_number' => '09174443333',
        'email' => 'hub@rizalmulti.com',
        'is_active' => true,
    ]);

    $inactivePlumbing = Supplier::factory()->inactive()->create([
        'supplier_name' => 'Morong Pipe Depot',
        'category' => 'Plumbing Supply',
        'contact_person' => 'Marco Reyes',
        'phone_number' => '09186662222',
        'email' => 'orders@morongpipe.com',
    ]);

    actingAs($admin)
        ->get(route('suppliers'))
        ->assertOk()
        ->assertSee('Supplier Management')
        ->assertSee('SunPower Rizal Trading')
        ->assertSee('Solar Equipment')
        ->assertSee('Rizal Multi-Supply Hub')
        ->assertSee('General Hardware')
        ->assertSee('Morong Pipe Depot');

    // Verify eager-loaded products_count
    $loadedSolar = Supplier::query()->with('products')->withCount('products')->findOrFail($solarSupplier->id);
    expect($loadedSolar->products_count)->toBe(2);
    expect($loadedSolar->products->first()->pivot->created_at)->not->toBeNull();

    $component = Livewire::test('pages::suppliers');

    expect($component->instance()->stats)->toBe([
        'total' => 3,
        'active' => 2,
        'inactive' => 1,
    ]);

    $component
        // Filter by status
        ->set('statusFilter', 'active')
        ->assertSee('SunPower Rizal Trading')
        ->assertSee('Rizal Multi-Supply Hub')
        ->assertDontSee('Morong Pipe Depot')
        ->set('statusFilter', 'inactive')
        ->assertSee('Morong Pipe Depot')
        ->assertDontSee('SunPower Rizal Trading')
        ->set('statusFilter', 'all')
        // Filter by typed category
        ->set('categoryFilter', 'Solar Equipment')
        ->assertSee('SunPower Rizal Trading')
        ->assertDontSee('Rizal Multi-Supply Hub')
        ->assertDontSee('Morong Pipe Depot')
        ->set('categoryFilter', 'General Hardware')
        ->assertSee('Rizal Multi-Supply Hub')
        ->assertDontSee('SunPower Rizal Trading')
        ->assertDontSee('Morong Pipe Depot')
        ->call('clearFilters')
        // Search by category, contact person, and phone
        ->set('search', 'Plumbing Supply')
        ->assertSee('Morong Pipe Depot')
        ->assertDontSee('SunPower Rizal Trading')
        ->set('search', 'Elena Cruz')
        ->assertSee('SunPower Rizal Trading')
        ->assertDontSee('Morong Pipe Depot')
        ->set('search', '09186662222')
        ->assertSee('Morong Pipe Depot')
        ->assertDontSee('SunPower Rizal Trading');

    expect($inactivePlumbing->is_active)->toBeFalse();
    expect($generalSupplier->category)->toBe('General Hardware');
});

test('admin can create a supplier with a typed category and update category and status from the modal', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin);

    $component = Livewire::test('pages::suppliers')
        ->call('openAddModal')
        ->assertSet('showAddModal', true)
        ->assertSet('category', '')
        ->assertSet('is_active', '1')
        ->set('supplier_name', 'Rizal All-In Builders Supply')
        ->set('category', 'General Hardware')
        ->set('contact_person', '')
        ->set('phone_number', '09171234567')
        ->set('email', 'contact@rizalallin.com')
        ->set('address', '120 National Road, Morong, Rizal')
        ->set('is_active', '1')
        ->call('createSupplier')
        ->assertHasNoErrors()
        ->assertSet('showAddModal', false);

    $supplier = Supplier::where('email', 'contact@rizalallin.com')->first();

    expect($supplier)->not->toBeNull();
    expect($supplier->category)->toBe('General Hardware');
    expect($supplier->contact_person)->toBeNull();
    expect($supplier->is_active)->toBeTrue();

    // Update category, details, and deactivate via View/Edit modal
    $component
        ->call('openEditModal', $supplier->id)
        ->assertSet('showEditModal', true)
        ->assertSet('category', 'General Hardware')
        ->set('supplier_name', 'Rizal Steel & Fabrication Corp')
        ->set('category', 'Steel & Metals')
        ->set('contact_person', 'Carlos Mendoza')
        ->set('is_active', '0')
        ->call('updateSupplier')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $supplier->refresh();

    expect($supplier->supplier_name)->toBe('Rizal Steel & Fabrication Corp');
    expect($supplier->category)->toBe('Steel & Metals');
    expect($supplier->contact_person)->toBe('Carlos Mendoza');
    expect($supplier->is_active)->toBeFalse();
    expect($component->instance()->stats)->toBe([
        'total' => 1,
        'active' => 0,
        'inactive' => 1,
    ]);

    // Update category again and re-activate
    $component
        ->call('openEditModal', $supplier->id)
        ->assertSet('category', 'Steel & Metals')
        ->assertSet('is_active', '0')
        ->set('category', 'Roofing & Framing')
        ->set('is_active', '1')
        ->call('updateSupplier')
        ->assertHasNoErrors();

    expect($supplier->fresh()->category)->toBe('Roofing & Framing');
    expect($supplier->fresh()->is_active)->toBeTrue();
});

test('validation rejects missing required fields, missing category, and invalid email format on create and update', function () {
    $admin = User::factory()->admin()->create();
    $supplier = Supplier::factory()->create();

    actingAs($admin);

    Livewire::test('pages::suppliers')
        ->call('openAddModal')
        ->set('supplier_name', '')
        ->set('category', '')
        ->set('phone_number', '')
        ->set('email', 'not-a-valid-email')
        ->set('address', '')
        ->call('createSupplier')
        ->assertHasErrors([
            'supplier_name' => 'required',
            'category' => 'required',
            'phone_number' => 'required',
            'email' => 'email',
            'address' => 'required',
        ]);

    expect(Supplier::count())->toBe(1);

    Livewire::test('pages::suppliers')
        ->call('openEditModal', $supplier->id)
        ->set('supplier_name', '')
        ->set('category', '')
        ->set('email', 'bad-email')
        ->call('updateSupplier')
        ->assertHasErrors([
            'supplier_name' => 'required',
            'category' => 'required',
            'email' => 'email',
        ]);
});
