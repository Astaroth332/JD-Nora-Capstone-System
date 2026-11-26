<?php

use App\Models\Product;
use App\Models\Service;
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
    $service = Service::factory()->create(['service_name' => 'General Contracting & Civil Works']);
    $supplier = Supplier::factory()->create([
        'supplier_name' => 'Original Hardware',
        'service_id' => $service->id,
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
        ->set('service_id', (string) $service->id)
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

test('admin can view suppliers with service and linked product count, search, and filter by status and service', function () {
    $admin = User::factory()->admin()->create();
    $solarService = Service::factory()->create(['service_name' => 'Solar Installation']);
    $plumbingService = Service::factory()->create(['service_name' => 'Plumbing & Piping Systems']);

    $solarSupplier = Supplier::factory()->create([
        'supplier_name' => 'SunPower Rizal Trading',
        'service_id' => $solarService->id,
        'contact_person' => 'Elena Cruz',
        'phone_number' => '09175551111',
        'email' => 'sales@sunpowerrizal.com',
        'is_active' => true,
    ]);
    $products = Product::factory()->count(2)->create(['service_id' => $solarService->id]);
    $solarSupplier->products()->attach([$products[0]->id, $products[1]->id]);

    $generalSupplier = Supplier::factory()->general()->create([
        'supplier_name' => 'Rizal Multi-Supply Hub',
        'contact_person' => 'Ana Santos',
        'phone_number' => '09174443333',
        'email' => 'hub@rizalmulti.com',
        'is_active' => true,
    ]);

    $inactivePlumbing = Supplier::factory()->inactive()->create([
        'supplier_name' => 'Morong Pipe Depot',
        'service_id' => $plumbingService->id,
        'contact_person' => 'Marco Reyes',
        'phone_number' => '09186662222',
        'email' => 'orders@morongpipe.com',
    ]);

    actingAs($admin)
        ->get(route('suppliers'))
        ->assertOk()
        ->assertSee('Supplier Management')
        ->assertSee('SunPower Rizal Trading')
        ->assertSee('Solar Installation')
        ->assertSee('Rizal Multi-Supply Hub')
        ->assertSee('General / Multi-Service Supplier')
        ->assertSee('Morong Pipe Depot');

    // Verify relationships and eager-loaded products_count
    $loadedSolar = Supplier::query()->with(['service', 'products'])->withCount('products')->findOrFail($solarSupplier->id);
    expect($loadedSolar->service->is($solarService))->toBeTrue();
    expect($loadedSolar->products_count)->toBe(2);
    expect($loadedSolar->products->first()->pivot->created_at)->not->toBeNull();
    expect($solarService->suppliers()->pluck('id')->all())->toContain($solarSupplier->id);
    expect($generalSupplier->service)->toBeNull();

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
        // Filter by specific service
        ->set('serviceFilter', (string) $solarService->id)
        ->assertSee('SunPower Rizal Trading')
        ->assertDontSee('Rizal Multi-Supply Hub')
        ->assertDontSee('Morong Pipe Depot')
        // Filter by General / Multi-Service (service_id IS NULL)
        ->set('serviceFilter', 'general')
        ->assertSee('Rizal Multi-Supply Hub')
        ->assertDontSee('SunPower Rizal Trading')
        ->assertDontSee('Morong Pipe Depot')
        ->call('clearFilters')
        // Search by service name, contact person, email, and phone
        ->set('search', 'Plumbing')
        ->assertSee('Morong Pipe Depot')
        ->assertDontSee('SunPower Rizal Trading')
        ->set('search', 'Elena Cruz')
        ->assertSee('SunPower Rizal Trading')
        ->assertDontSee('Morong Pipe Depot')
        ->set('search', '09186662222')
        ->assertSee('Morong Pipe Depot')
        ->assertDontSee('SunPower Rizal Trading');

    expect($inactivePlumbing->is_active)->toBeFalse();
});

test('admin can create a supplier with a service or as general multi-service and update service and status from the modal', function () {
    $admin = User::factory()->admin()->create();
    $civilService = Service::factory()->create(['service_name' => 'General Contracting & Civil Works']);
    $metalService = Service::factory()->create(['service_name' => 'Metal Fabrications & Artistry']);

    actingAs($admin);

    // Create a General / Multi-Service Supplier (service_id = null)
    $component = Livewire::test('pages::suppliers')
        ->call('openAddModal')
        ->assertSet('showAddModal', true)
        ->assertSet('service_id', '')
        ->assertSet('is_active', '1')
        ->set('supplier_name', 'Rizal All-In Builders Supply')
        ->set('service_id', '')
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
    expect($supplier->service_id)->toBeNull();
    expect($supplier->contact_person)->toBeNull();
    expect($supplier->is_active)->toBeTrue();

    // Assign a specific service, update details, and deactivate via View/Edit modal
    $component
        ->call('openEditModal', $supplier->id)
        ->assertSet('showEditModal', true)
        ->assertSet('service_id', '')
        ->set('supplier_name', 'Rizal Steel & Fabrication Corp')
        ->set('service_id', (string) $metalService->id)
        ->set('contact_person', 'Carlos Mendoza')
        ->set('is_active', '0')
        ->call('updateSupplier')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $supplier->refresh();

    expect($supplier->supplier_name)->toBe('Rizal Steel & Fabrication Corp');
    expect($supplier->service_id)->toBe($metalService->id);
    expect($supplier->contact_person)->toBe('Carlos Mendoza');
    expect($supplier->is_active)->toBeFalse();
    expect($component->instance()->stats)->toBe([
        'total' => 1,
        'active' => 0,
        'inactive' => 1,
    ]);

    // Switch to another service and re-activate, then back to General (null)
    $component
        ->call('openEditModal', $supplier->id)
        ->assertSet('service_id', (string) $metalService->id)
        ->assertSet('is_active', '0')
        ->set('service_id', (string) $civilService->id)
        ->set('is_active', '1')
        ->call('updateSupplier')
        ->assertHasNoErrors();

    expect($supplier->fresh()->service_id)->toBe($civilService->id);
    expect($supplier->fresh()->is_active)->toBeTrue();

    $component
        ->call('openEditModal', $supplier->id)
        ->set('service_id', '')
        ->call('updateSupplier')
        ->assertHasNoErrors();

    expect($supplier->fresh()->service_id)->toBeNull();
});

test('validation rejects missing required fields, invalid email format, and invalid service_id on create and update', function () {
    $admin = User::factory()->admin()->create();
    $supplier = Supplier::factory()->create();

    actingAs($admin);

    Livewire::test('pages::suppliers')
        ->call('openAddModal')
        ->set('supplier_name', '')
        ->set('service_id', '999999')
        ->set('phone_number', '')
        ->set('email', 'not-a-valid-email')
        ->set('address', '')
        ->call('createSupplier')
        ->assertHasErrors([
            'supplier_name' => 'required',
            'service_id' => 'exists',
            'phone_number' => 'required',
            'email' => 'email',
            'address' => 'required',
        ]);

    expect(Supplier::count())->toBe(1);

    Livewire::test('pages::suppliers')
        ->call('openEditModal', $supplier->id)
        ->set('supplier_name', '')
        ->set('service_id', '888888')
        ->set('email', 'bad-email')
        ->call('updateSupplier')
        ->assertHasErrors([
            'supplier_name' => 'required',
            'service_id' => 'exists',
            'email' => 'email',
        ]);
});
