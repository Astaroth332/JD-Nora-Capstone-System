<?php

use App\Mail\AppointmentReminderMail;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

test('reminder command sends 24-hour reminder emails only for eligible upcoming appointments once', function () {
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

    // Eligible: 22 hours away, active, reminder not yet sent
    $eligibleClient = Client::factory()->create(['name' => 'Elena Reminder', 'email' => 'elena@example.com']);
    $eligibleAppointment = Appointment::factory()->for($eligibleClient)->create([
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'ongoing',
        'reminder_sent_at' => null,
    ]);

    // Too far: 46 hours away
    $farClient = Client::factory()->create(['email' => 'far@example.com']);
    $farAppointment = Appointment::factory()->for($farClient)->create([
        'scheduled_date' => '2026-12-06',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    // Already passed: 2 hours ago
    $pastClient = Client::factory()->create(['email' => 'past@example.com']);
    Appointment::factory()->for($pastClient)->create([
        'scheduled_date' => '2026-12-04',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'ongoing',
    ]);

    // Cancelled: within 24 hours, should be skipped
    $cancelledClient = Client::factory()->create(['email' => 'cancelled@example.com']);
    Appointment::factory()->for($cancelledClient)->create([
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'cancelled',
    ]);

    // First run sends exactly 1 reminder
    artisan('appointments:send-reminders')
        ->expectsOutput('Sent 1 appointment reminder(s).')
        ->assertSuccessful();

    Mail::assertQueued(AppointmentReminderMail::class, 1);
    Mail::assertQueued(AppointmentReminderMail::class, function (AppointmentReminderMail $mail) use ($eligibleClient, $eligibleAppointment): bool {
        return $mail->hasTo($eligibleClient->email)
            && $mail->appointment->is($eligibleAppointment)
            && str_contains($mail->reminderUrl, '/appointment/'.$eligibleAppointment->id.'/reminder')
            && str_contains($mail->reminderUrl, 'signature=');
    });

    expect($eligibleAppointment->fresh()->reminder_sent_at)->not->toBeNull();
    expect($farAppointment->fresh()->reminder_sent_at)->toBeNull();

    // Second run does not duplicate the reminder
    artisan('appointments:send-reminders')
        ->expectsOutput('Sent 0 appointment reminder(s).')
        ->assertSuccessful();

    Mail::assertQueuedCount(1);

    Carbon::setTestNow();
});

test('reminder signed url renders appointment details and rejects tampered or expired links with 403', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

    $staff = User::factory()->create(['fname' => 'Marco', 'lname' => 'Engineer', 'role' => 'staff']);
    $service = Service::factory()->create(['service_name' => 'Solar Installation']);
    $client = Client::factory()->create(['name' => 'Liza Santos']);
    $inquiry = Inquiry::factory()->for($client)->create(['job_description' => 'Install 5kW rooftop solar']);
    $inquiry->services()->attach($service);

    $appointment = Appointment::factory()->for($client)->for($inquiry)->create([
        'user_id' => $staff->id,
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'ongoing',
    ]);

    $reminderUrl = $appointment->reminderUrl();

    // Expires 24 hours after scheduled_at
    parse_str((string) parse_url($reminderUrl, PHP_URL_QUERY), $query);
    expect((int) $query['expires'])->toBe($appointment->scheduledAt()->addHours(24)->timestamp);

    get($reminderUrl)
        ->assertOk()
        ->assertSee('24-Hour Appointment Reminder')
        ->assertSee('Liza Santos')
        ->assertSee('Marco Engineer')
        ->assertSee('Solar Installation')
        ->assertSee('Install 5kW rooftop solar');

    // Unsigned link returns 403
    get('/appointment/'.$appointment->id.'/reminder')
        ->assertForbidden()
        ->assertSee('This Booking Link Is Invalid or Has Expired');

    // Tampered signature returns 403
    get($reminderUrl.'tampered')
        ->assertForbidden();

    // Expired link (> 24h after appointment) returns 403
    Carbon::setTestNow(Carbon::parse('2026-12-06 08:01:00'));
    get($reminderUrl)
        ->assertForbidden();

    Carbon::setTestNow();
});

test('appointment reminder email includes raw clickable signed url in plain text and button in html', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

    $appointment = Appointment::factory()->create([
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'ongoing',
    ]);

    $url = $appointment->reminderUrl();
    $mailable = new AppointmentReminderMail($appointment, $url);

    $mailable->assertSeeInHtml('View Appointment Reminder Details');
    $mailable->assertSeeInHtml('Saturday, December 5, 2026');
    $mailable->assertSeeInText($url);

    Carbon::setTestNow();
});

test('rescheduling an appointment clears reminder_sent_at so a fresh reminder can be sent later', function () {
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));

    User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);

    $inquiry = Inquiry::factory()->create(['status' => 'pending']);
    $appointment = Appointment::factory()->for($inquiry)->create([
        'client_id' => $inquiry->client_id,
        'scheduled_date' => '2026-12-05',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
        'reminder_sent_at' => now()->subHour(),
    ]);

    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->set('newDate', '2026-12-08')
        ->set('newPeriod', 'afternoon')
        ->call('reschedule')
        ->assertHasNoErrors();

    expect($appointment->fresh()->reminder_sent_at)->toBeNull();

    Carbon::setTestNow();
});
