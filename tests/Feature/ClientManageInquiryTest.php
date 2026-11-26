<?php

use App\Mail\BookingUpdateMail;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

use function Pest\Laravel\get;

test('valid signed url loads details and allows editing, rescheduling, and cancelling when more than 24 hours away', function () {
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));

    User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $oldService = Service::factory()->create(['service_name' => 'Electrical Services']);
    $newService = Service::factory()->create(['service_name' => 'Solar Installation']);

    $client = Client::factory()->create([
        'name' => 'Juan Dela Cruz',
        'phone' => '09111111111',
        'address' => 'Old Address',
    ]);

    $inquiry = Inquiry::factory()->for($client)->create([
        'job_description' => 'Initial wiring scope',
        'status' => 'pending',
    ]);
    $inquiry->services()->attach($oldService);

    $appointment = Appointment::factory()->for($client)->for($inquiry)->create([
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $signedUrl = $inquiry->manageUrl($appointment);

    // Signed URL expires at scheduled_at + 24 hours
    parse_str((string) parse_url($signedUrl, PHP_URL_QUERY), $query);
    expect((int) $query['expires'])->toBe($appointment->scheduledAt()->addHours(24)->timestamp);

    get($signedUrl)
        ->assertOk()
        ->assertSee('Juan Dela Cruz')
        ->assertSee('Initial wiring scope')
        ->assertSee('Electrical Services');

    // Edit inquiry details
    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->set('clientPhone', '09222222222')
        ->set('clientAddress', '65 National Road, Morong')
        ->set('jobDescription', 'Updated solar + wiring scope')
        ->set('selectedServices', [$newService->id])
        ->call('updateInquiry')
        ->assertHasNoErrors();

    expect($client->fresh()->phone)->toBe('09222222222');
    expect($client->fresh()->address)->toBe('65 National Road, Morong');
    expect($inquiry->fresh()->job_description)->toBe('Updated solar + wiring scope');
    expect($inquiry->fresh()->services()->pluck('services.id')->all())->toBe([$newService->id]);

    // Reschedule in place to a new open slot
    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->set('newDate', '2026-12-07')
        ->set('newPeriod', 'afternoon')
        ->call('reschedule')
        ->assertHasNoErrors();

    $appointment->refresh();
    expect($appointment->scheduled_date->toDateString())->toBe('2026-12-07');
    expect($appointment->start_time)->toBe('13:00:00');
    expect($appointment->end_time)->toBe('17:00:00');
    expect(Appointment::where('inquiry_id', $inquiry->id)->count())->toBe(1);
    Mail::assertQueued(BookingUpdateMail::class);

    // Cancel appointment and sync inquiry status
    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->call('cancel')
        ->assertHasNoErrors();

    expect($appointment->fresh()->status)->toBe('cancelled');
    expect($inquiry->fresh()->status)->toBe('cancelled');

    Carbon::setTestNow();
});

test('modifications are locked in UI and rejected on backend when appointment is within 24 hours', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

    User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $service = Service::factory()->create();
    $client = Client::factory()->create(['name' => 'Urgent Client']);
    $inquiry = Inquiry::factory()->for($client)->create([
        'job_description' => 'Original urgent description',
        'status' => 'ongoing',
    ]);
    $inquiry->services()->attach($service);

    // 22 hours away (within 24-hour cutoff)
    $appointment = Appointment::factory()->for($client)->for($inquiry)->create([
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'ongoing',
    ]);

    // Signed URL still opens in read-only mode
    get($inquiry->manageUrl($appointment))
        ->assertOk()
        ->assertSee('Urgent Client')
        ->assertSee('Online editing, rescheduling, and cancellation close 24 hours before your scheduled appointment. Please contact our team directly for urgent changes.');

    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->assertSet('canEditDetails', false)
        ->assertSet('canRescheduleOrCancel', false)
        ->set('jobDescription', 'Tampered description')
        ->call('updateInquiry')
        ->assertHasErrors(['inquiry'])
        ->set('newDate', '2026-12-08')
        ->set('newPeriod', 'afternoon')
        ->call('reschedule')
        ->assertHasErrors(['reschedule'])
        ->call('cancel')
        ->assertHasErrors(['cancel']);

    expect($inquiry->fresh()->job_description)->toBe('Original urgent description');
    expect($appointment->fresh()->scheduled_date->toDateString())->toBe('2026-12-05');
    expect($appointment->fresh()->status)->toBe('ongoing');

    Carbon::setTestNow();
});

test('quoted inquiry locks editing details while still allowing cancellation without overwriting quoted status', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));

    $service = Service::factory()->create();
    $inquiry = Inquiry::factory()->create([
        'job_description' => 'Quoted job',
        'status' => 'quoted',
    ]);
    $inquiry->services()->attach($service);

    $appointment = Appointment::factory()->for($inquiry)->create([
        'client_id' => $inquiry->client_id,
        'scheduled_date' => '2026-12-06',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->assertSet('canEditDetails', false)
        ->assertSet('canRescheduleOrCancel', true)
        ->set('jobDescription', 'Attempted edit after quote')
        ->call('updateInquiry')
        ->assertHasErrors(['inquiry'])
        ->call('cancel')
        ->assertHasNoErrors();

    expect($inquiry->fresh()->job_description)->toBe('Quoted job');
    expect($inquiry->fresh()->status)->toBe('quoted');
    expect($appointment->fresh()->status)->toBe('cancelled');

    Carbon::setTestNow();
});

test('reschedule fails gracefully if target slot is already taken for the assigned staff or at full capacity', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));

    $assignedStaff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);

    $inquiry = Inquiry::factory()->create(['status' => 'ongoing']);
    $appointment = Appointment::factory()->for($inquiry)->create([
        'client_id' => $inquiry->client_id,
        'user_id' => $assignedStaff->id,
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'ongoing',
    ]);

    // Another active booking already holds the target slot for the same assigned staff
    Appointment::factory()->create([
        'user_id' => $assignedStaff->id,
        'scheduled_date' => '2026-12-08',
        'start_time' => '13:00:00',
        'end_time' => '17:00:00',
        'status' => 'ongoing',
    ]);

    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->set('newDate', '2026-12-08')
        ->set('newPeriod', 'afternoon')
        ->call('reschedule')
        ->assertHasErrors(['reschedule'])
        ->assertSee('That schedule slot was just taken. Please pick another time.');

    // Original appointment remains unchanged
    expect($appointment->fresh()->scheduled_date->toDateString())->toBe('2026-12-05');
    expect($appointment->fresh()->start_time)->toBe('08:00:00');

    Carbon::setTestNow();
});

test('unsigned, tampered, or expired signed url returns 403 with friendly custom view', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));

    $inquiry = Inquiry::factory()->create();
    $appointment = Appointment::factory()->for($inquiry)->create([
        'client_id' => $inquiry->client_id,
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
    ]);

    // Unsigned URL
    get('/inquiry/'.$inquiry->id.'/manage')
        ->assertForbidden()
        ->assertSee('This Booking Link Is Invalid or Has Expired');

    // Tampered signature
    $validUrl = $inquiry->manageUrl($appointment);
    get($validUrl.'tampered')
        ->assertForbidden()
        ->assertSee('This Booking Link Is Invalid or Has Expired');

    // Expired URL (> 24 hours after scheduled_at)
    Carbon::setTestNow(Carbon::parse('2026-12-06 08:01:00'));
    get($validUrl)
        ->assertForbidden()
        ->assertSee('This Booking Link Is Invalid or Has Expired');

    Carbon::setTestNow();
});

test('inquiry without appointment generates a 14-day signed url', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));

    $inquiry = Inquiry::factory()->create();
    $url = $inquiry->manageUrl();

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    expect((int) $query['expires'])->toBe(now()->addDays(14)->timestamp);

    get($url)->assertOk();

    Carbon::setTestNow();
});
