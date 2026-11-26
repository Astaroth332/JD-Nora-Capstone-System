<?php

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to login from the appointments page', function () {
    get(route('appointments'))
        ->assertRedirect(route('login'));
});

test('non-admin staff cannot access the admin appointments page', function () {
    $staff = User::factory()->create(['role' => 'staff']);

    actingAs($staff)
        ->get(route('appointments'))
        ->assertForbidden();
});

test('admins can view appointments and only see available active staff in the dropdown', function () {
    $admin = User::factory()->admin()->create(['fname' => 'Admin', 'lname' => 'Owner']);
    $availableStaff = User::factory()->create(['fname' => 'Maria', 'lname' => 'Santos', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $onLeaveStaff = User::factory()->unavailable('leave')->create(['fname' => 'Pedro', 'lname' => 'Leave']);
    $inactiveStaff = User::factory()->create(['fname' => 'Jose', 'lname' => 'Inactive', 'role' => 'staff', 'status' => 'available', 'is_active' => false]);

    $client = Client::factory()->create(['name' => 'Juan Dela Cruz']);
    $service = Service::factory()->create(['service_name' => 'AC Cleaning']);
    $inquiry = Inquiry::factory()->for($client)->create();
    $inquiry->services()->attach($service);

    $appointment = Appointment::factory()->for($client)->for($inquiry)->create([
        'scheduled_date' => '2026-12-01',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
    ]);

    actingAs($admin)
        ->get(route('appointments'))
        ->assertOk()
        ->assertSee('Juan Dela Cruz')
        ->assertSee('AC Cleaning')
        ->assertSee($availableStaff->name)
        ->assertDontSee($onLeaveStaff->name)
        ->assertDontSee($inactiveStaff->name);

    $staffOptionIds = Livewire::test('pages::appointments')
        ->instance()
        ->staffOptionsFor($appointment)
        ->pluck('id')
        ->all();

    expect($staffOptionIds)->toBe([$availableStaff->id]);
});

test('admin deploying staff turns a pending appointment ongoing and unassigning reverts it to pending', function () {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create(['fname' => 'Ana', 'lname' => 'Reyes', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $inquiry = Inquiry::factory()->create(['status' => 'pending']);
    $appointment = Appointment::factory()->for($inquiry)->create([
        'client_id' => $inquiry->client_id,
        'user_id' => null,
        'status' => 'pending',
    ]);

    actingAs($admin);

    Livewire::test('pages::appointments')
        ->call('assignStaff', $appointment->id, (string) $staff->id)
        ->assertHasNoErrors();

    expect($appointment->fresh()->user_id)->toBe($staff->id);
    expect($appointment->fresh()->status)->toBe('ongoing');
    expect($inquiry->fresh()->status)->toBe('ongoing');
    expect($appointment->fresh()->assignedStaff?->is($staff))->toBeTrue();

    Livewire::test('pages::appointments')
        ->call('assignStaff', $appointment->id, '')
        ->assertHasNoErrors();

    expect($appointment->fresh()->user_id)->toBeNull();
    expect($appointment->fresh()->status)->toBe('pending');
    expect($inquiry->fresh()->status)->toBe('pending');
});

test('admin cannot deploy an unavailable or inactive staff member', function () {
    $admin = User::factory()->admin()->create();
    $unavailableStaff = User::factory()->unavailable()->create();
    $inactiveStaff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => false]);
    $appointment = Appointment::factory()->create(['user_id' => null]);

    actingAs($admin);

    Livewire::test('pages::appointments')
        ->call('assignStaff', $appointment->id, (string) $unavailableStaff->id);

    expect($appointment->fresh()->user_id)->toBeNull();

    Livewire::test('pages::appointments')
        ->call('assignStaff', $appointment->id, (string) $inactiveStaff->id);

    expect($appointment->fresh()->user_id)->toBeNull();
});

test('admin cannot double-book a staff member in an overlapping slot but can assign a different slot', function () {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create(['fname' => 'Carlo', 'lname' => 'Mendoza', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);

    $firstMorning = Appointment::factory()->create([
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'user_id' => $staff->id,
    ]);

    $overlappingMorning = Appointment::factory()->create([
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'user_id' => null,
    ]);

    $afternoonSlot = Appointment::factory()->create([
        'scheduled_date' => '2026-12-05',
        'start_time' => '13:00:00',
        'end_time' => '17:00:00',
        'user_id' => null,
    ]);

    actingAs($admin);

    Livewire::test('pages::appointments')
        ->call('assignStaff', $overlappingMorning->id, (string) $staff->id);

    expect($overlappingMorning->fresh()->user_id)->toBeNull();

    Livewire::test('pages::appointments')
        ->call('assignStaff', $afternoonSlot->id, (string) $staff->id);

    expect($afternoonSlot->fresh()->user_id)->toBe($staff->id);
    expect($firstMorning->fresh()->user_id)->toBe($staff->id);
});

test('admin can filter appointments by assignment status and search term', function () {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);

    $unassignedClient = Client::factory()->create(['name' => 'Elena Unassigned']);
    $assignedClient = Client::factory()->create(['name' => 'Marco Assigned']);

    Appointment::factory()->for($unassignedClient)->create(['user_id' => null]);
    Appointment::factory()->for($assignedClient)->create(['user_id' => $staff->id]);

    actingAs($admin);

    Livewire::test('pages::appointments')
        ->set('filter', 'unassigned')
        ->assertSee('Elena Unassigned')
        ->assertDontSee('Marco Assigned')
        ->set('filter', 'assigned')
        ->assertSee('Marco Assigned')
        ->assertDontSee('Elena Unassigned')
        ->set('filter', 'all')
        ->set('search', 'Elena')
        ->assertSee('Elena Unassigned')
        ->assertDontSee('Marco Assigned');
});

test('admin can filter by status, service, and date and open appointment details', function () {
    $admin = User::factory()->admin()->create();
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $renovation = Service::factory()->create(['service_name' => 'Home Renovation']);

    $clientOne = Client::factory()->create(['name' => 'Carlos Solar']);
    $inquiryOne = Inquiry::factory()->for($clientOne)->create(['job_description' => 'Install rooftop panels']);
    $inquiryOne->services()->attach($solar);
    $appointmentOne = Appointment::factory()->for($clientOne)->for($inquiryOne)->create([
        'scheduled_date' => '2026-12-10',
        'status' => 'pending',
    ]);

    $clientTwo = Client::factory()->create(['name' => 'Rosa Renovation']);
    $inquiryTwo = Inquiry::factory()->for($clientTwo)->create(['job_description' => 'Kitchen remodel']);
    $inquiryTwo->services()->attach($renovation);
    Appointment::factory()->for($clientTwo)->for($inquiryTwo)->create([
        'scheduled_date' => '2026-12-15',
        'status' => 'completed',
    ]);

    actingAs($admin);

    Livewire::test('pages::appointments')
        ->set('statusFilter', 'completed')
        ->assertSee('Rosa Renovation')
        ->assertDontSee('Carlos Solar')
        ->set('statusFilter', 'all')
        ->set('serviceFilter', (string) $solar->id)
        ->assertSee('Carlos Solar')
        ->assertDontSee('Rosa Renovation')
        ->set('serviceFilter', 'all')
        ->set('dateFilter', '2026-12-15')
        ->assertSee('Rosa Renovation')
        ->assertDontSee('Carlos Solar')
        ->call('clearFilters')
        ->call('viewAppointment', $appointmentOne->id)
        ->assertSet('showDetailsModal', true)
        ->assertSee('Install rooftop panels');
});

test('admin can switch an appointment and its inquiry between ongoing, completed, and cancelled at any time', function () {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);

    $inquiry = Inquiry::factory()->create(['status' => 'pending']);
    $appointment = Appointment::factory()->for($inquiry)->create([
        'client_id' => $inquiry->client_id,
        'status' => 'pending',
        'user_id' => $staff->id,
    ]);

    actingAs($admin);

    Livewire::test('pages::appointments')
        ->call('updateStatus', $appointment->id, 'completed')
        ->assertHasNoErrors();

    expect($appointment->fresh()->status)->toBe('completed');
    expect($inquiry->fresh()->status)->toBe('completed');

    Livewire::test('pages::appointments')
        ->call('updateStatus', $appointment->id, 'cancelled')
        ->assertHasNoErrors();

    expect($appointment->fresh()->status)->toBe('cancelled');
    expect($inquiry->fresh()->status)->toBe('cancelled');

    Livewire::test('pages::appointments')
        ->call('updateStatus', $appointment->id, 'ongoing')
        ->assertHasNoErrors();

    expect($appointment->fresh()->status)->toBe('ongoing');
    expect($inquiry->fresh()->status)->toBe('ongoing');
});

test('non-admin staff cannot update appointment status', function () {
    $staff = User::factory()->create(['role' => 'staff']);
    $appointment = Appointment::factory()->create(['status' => 'pending']);

    actingAs($staff);

    Livewire::test('pages::appointments')
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe('pending');
});
