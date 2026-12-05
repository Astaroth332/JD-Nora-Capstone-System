<?php

use App\Models\Service;
use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to login from user management', function () {
    get(route('users'))
        ->assertRedirect(route('login'));
});

test('non-admin staff receive 403 on user management', function () {
    $staff = User::factory()->create(['role' => 'staff']);

    actingAs($staff)
        ->get(route('users'))
        ->assertForbidden();
});

test('admin sidebar shows User Management instead of Create Staff Account and loads accurate staff summary counts', function () {
    $admin = User::factory()->admin()->create(['fname' => 'Admin', 'lname' => 'Owner']);
    User::factory()->count(2)->create(['role' => 'staff', 'status' => 'available']);
    User::factory()->create(['role' => 'staff', 'status' => 'unavailable']);
    User::factory()->create(['role' => 'staff', 'status' => 'leave']);

    actingAs($admin)
        ->get(route('users'))
        ->assertOk()
        ->assertSee('User Management')
        ->assertDontSee('Create Staff Account');

    $component = Livewire::test('pages::users');

    expect($component->instance()->stats)->toBe([
        'total_staff' => 4,
        'available' => 2,
        'unavailable' => 1,
        'on_leave' => 1,
    ]);
});

test('admin can add a new staff user and summary counts update immediately', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $component = Livewire::test('pages::users')
        ->call('openAddModal')
        ->assertSet('showAddModal', true)
        ->set('fname', 'Maria')
        ->set('lname', 'Santos')
        ->set('email', 'maria.santos@example.com')
        ->set('phone_number', '09171234567')
        ->set('birthday', '1996-04-12')
        ->set('address', '65 National Road, Morong, Rizal')
        ->set('role', 'staff')
        ->set('status', 'available')
        ->set('password', 'SecretPass123!')
        ->set('password_confirmation', 'SecretPass123!')
        ->call('createUser')
        ->assertHasNoErrors()
        ->assertSet('showAddModal', false);

    $created = User::where('email', 'maria.santos@example.com')->first();

    expect($created)->not->toBeNull();
    expect($created->name)->toBe('Maria Santos');
    expect($created->role)->toBe('staff');
    expect($created->status)->toBe('available');
    expect(Hash::check('SecretPass123!', $created->password))->toBeTrue();
    Notification::assertSentTo($created, QueuedVerifyEmail::class);

    expect($component->instance()->stats)->toBe([
        'total_staff' => 1,
        'available' => 1,
        'unavailable' => 0,
        'on_leave' => 0,
    ]);
});

test('admin can edit a user with pre-filled details, keep password unchanged when blank, and update staff summary counts', function () {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create([
        'fname' => 'Pedro',
        'lname' => 'Cruz',
        'email' => 'pedro@example.com',
        'phone_number' => '09181112222',
        'birthday' => '1994-08-20',
        'address' => 'Morong, Rizal',
        'role' => 'staff',
        'status' => 'available',
        'password' => 'OriginalPass123!',
    ]);

    $originalHash = $staff->password;

    actingAs($admin);

    $component = Livewire::test('pages::users')
        ->call('openEditModal', $staff->id)
        ->assertSet('showEditModal', true)
        ->assertSet('fname', 'Pedro')
        ->assertSet('lname', 'Cruz')
        ->assertSet('email', 'pedro@example.com')
        ->assertSet('role', 'staff')
        ->assertSet('status', 'available')
        ->assertSet('password', '')
        ->set('fname', 'Pedro Miguel')
        ->set('status', 'leave')
        ->call('updateUser')
        ->assertHasNoErrors()
        ->assertSet('showEditModal', false);

    $staff->refresh();

    expect($staff->fname)->toBe('Pedro Miguel');
    expect($staff->status)->toBe('leave');
    expect($staff->password)->toBe($originalHash);
    expect(Hash::check('OriginalPass123!', $staff->password))->toBeTrue();

    expect($component->instance()->stats)->toBe([
        'total_staff' => 1,
        'available' => 0,
        'unavailable' => 0,
        'on_leave' => 1,
    ]);

    // Updating with a new password and changing status to unavailable
    $component
        ->call('openEditModal', $staff->id)
        ->set('status', 'unavailable')
        ->set('password', 'BrandNewPass123!')
        ->set('password_confirmation', 'BrandNewPass123!')
        ->call('updateUser')
        ->assertHasNoErrors();

    $staff->refresh();

    expect($staff->status)->toBe('unavailable');
    expect(Hash::check('BrandNewPass123!', $staff->password))->toBeTrue();
    expect($component->instance()->stats)->toBe([
        'total_staff' => 1,
        'available' => 0,
        'unavailable' => 1,
        'on_leave' => 0,
    ]);
});

test('admin cannot demote their own admin role', function () {
    $admin = User::factory()->admin()->create([
        'phone_number' => '09191112222',
        'birthday' => '1990-01-01',
    ]);

    actingAs($admin);

    Livewire::test('pages::users')
        ->call('openEditModal', $admin->id)
        ->set('role', 'staff')
        ->call('updateUser')
        ->assertHasErrors(['role']);

    expect($admin->fresh()->role)->toBe('admin');
});

test('admin can toggle a user account active or inactive via the modal and cannot deactivate themselves', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create([
        'phone_number' => '09191112222',
        'birthday' => '1990-01-01',
    ]);
    $staff = User::factory()->create([
        'fname' => 'Liza',
        'lname' => 'Reyes',
        'role' => 'staff',
        'status' => 'available',
        'is_active' => true,
        'phone_number' => '09172223333',
        'birthday' => '1995-05-15',
    ]);

    actingAs($admin);

    $component = Livewire::test('pages::users')
        ->assertSee('Active')
        ->call('openEditModal', $staff->id)
        ->assertSet('is_active', '1')
        ->set('is_active', '0')
        ->call('updateUser')
        ->assertHasNoErrors()
        ->assertSee('Inactive');

    expect($staff->fresh()->is_active)->toBeFalse();

    $component
        ->call('openEditModal', $staff->id)
        ->assertSet('is_active', '0')
        ->set('is_active', '1')
        ->call('updateUser')
        ->assertHasNoErrors();

    expect($staff->fresh()->is_active)->toBeTrue();

    // Admin cannot deactivate their own account
    $component
        ->call('openEditModal', $admin->id)
        ->set('is_active', '0')
        ->call('updateUser')
        ->assertHasErrors(['is_active']);

    expect($admin->fresh()->is_active)->toBeTrue();

    // Admin can create an inactive account directly from Add modal
    $component
        ->call('openAddModal')
        ->assertSet('is_active', '1')
        ->set('fname', 'Inactive')
        ->set('lname', 'Account')
        ->set('email', 'inactive.account@example.com')
        ->set('phone_number', '09173334444')
        ->set('birthday', '1993-03-03')
        ->set('address', 'Morong, Rizal')
        ->set('role', 'staff')
        ->set('status', 'unavailable')
        ->set('is_active', '0')
        ->set('password', 'SecretPass123!')
        ->set('password_confirmation', 'SecretPass123!')
        ->call('createUser')
        ->assertHasNoErrors();

    expect(User::where('email', 'inactive.account@example.com')->first()?->is_active)->toBeFalse();
});

test('admin can search and filter users by role and status', function () {
    $admin = User::factory()->admin()->create(['fname' => 'Boss', 'lname' => 'Admin']);
    User::factory()->create(['fname' => 'Elena', 'lname' => 'Tech', 'role' => 'staff', 'status' => 'available']);
    User::factory()->create(['fname' => 'Marco', 'lname' => 'Leave', 'role' => 'staff', 'status' => 'leave']);

    actingAs($admin);

    Livewire::test('pages::users')
        ->set('roleFilter', 'admin')
        ->assertSee('Boss Admin')
        ->assertDontSee('Elena Tech')
        ->set('roleFilter', 'staff')
        ->set('statusFilter', 'leave')
        ->assertSee('Marco Leave')
        ->assertDontSee('Elena Tech')
        ->call('clearFilters')
        ->set('search', 'Elena Tech')
        ->assertSee('Elena Tech')
        ->assertDontSee('Marco Leave');
});

test('admin can assign and update multiple service specialties for staff and view specialty badges', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $solar = Service::factory()->create(['service_name' => 'Solar Installation', 'is_active' => true]);
    $electrical = Service::factory()->create(['service_name' => 'Electrical Services', 'is_active' => true]);
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing', 'is_active' => true]);

    actingAs($admin);

    $component = Livewire::test('pages::users')
        ->call('openAddModal')
        ->set('fname', 'Multi')
        ->set('lname', 'Specialist')
        ->set('email', 'multi.specialist@example.com')
        ->set('phone_number', '09175556666')
        ->set('birthday', '1994-05-10')
        ->set('address', 'Morong, Rizal')
        ->set('role', 'staff')
        ->set('status', 'available')
        ->set('is_active', '1')
        ->set('selectedServiceIds', [(string) $solar->id, (string) $electrical->id])
        ->set('password', 'SecretPass123!')
        ->set('password_confirmation', 'SecretPass123!')
        ->call('createUser')
        ->assertHasNoErrors()
        ->assertSee('Solar Installation')
        ->assertSee('Electrical Services');

    $staff = User::where('email', 'multi.specialist@example.com')->firstOrFail();

    expect($staff->services()->orderBy('services.id')->pluck('services.id')->all())
        ->toBe([$solar->id, $electrical->id]);

    $component
        ->call('openEditModal', $staff->id)
        ->assertSet('selectedServiceIds', [(string) $solar->id, (string) $electrical->id])
        ->set('selectedServiceIds', [(string) $electrical->id, (string) $plumbing->id])
        ->call('updateUser')
        ->assertHasNoErrors()
        ->assertSee('Plumbing');

    expect($staff->fresh()->services()->orderBy('services.id')->pluck('services.id')->all())
        ->toBe([$electrical->id, $plumbing->id]);
});
