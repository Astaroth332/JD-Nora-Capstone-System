<?php

use App\Ai\Agents\BookingAssistant;
use App\Mail\AppointmentReminderMail;
use App\Mail\BookingUpdateMail;
use App\Models\Service;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\followingRedirects;

test('submitting an inquiry queues the booking email and renders the scheduled confirmation modal', function () {
    Mail::fake();

    $staff = User::factory()->create([
        'role' => 'staff',
        'status' => 'available',
        'is_active' => true,
    ]);

    $service = Service::factory()->create(['service_name' => 'Solar Installation']);
    $staff->services()->sync([$service->id]);

    $firstCarbon = now()->addDays(5);

    if ($firstCarbon->isSunday()) {
        $firstCarbon = $firstCarbon->addDay();
    }

    $secondCarbon = $firstCarbon->copy()->addDay();

    if ($secondCarbon->isSunday()) {
        $secondCarbon = $secondCarbon->addDay();
    }

    $firstDate = $firstCarbon->format('Y-m-d');
    $secondDate = $secondCarbon->format('Y-m-d');

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$service->id],
                    'status' => 'pending',
                    'staff_id' => $staff->id,
                    'scheduled_date' => $firstDate,
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Assigned Solar Installation specialist on 1st choice morning.',
            'email_summary' => 'Your Solar Installation visit has been scheduled.',
        ],
    ]);

    $response = followingRedirects()->post('/inquire', [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'phone' => '09171234567',
        'address' => '65 National Road, Morong, Rizal',
        'city' => 'Morong',
        'services' => [$service->id],
        'first_date' => $firstDate,
        'second_date' => $secondDate,
        'preferred_time' => 'morning',
        'job_description' => 'Need rooftop solar panel installation.',
    ]);

    $response
        ->assertOk()
        ->assertSee('data-test="inquiry-submitted-modal"', false)
        ->assertSee('Inquiry Submitted & Scheduled!')
        ->assertSee('Juan Dela Cruz')
        ->assertSee('juan@example.com')
        ->assertSee('Solar Installation')
        ->assertSee('8:00 AM');

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        return $mail->hasTo('juan@example.com')
            && $mail->appointment !== null;
    });
});

test('submitting an inquiry when no staff is available queues the fallback email and renders the received modal', function () {
    Mail::fake();
    BookingAssistant::fake();

    $service = Service::factory()->create(['service_name' => 'Plumbing']);
    $firstCarbon = now()->addDays(4);

    if ($firstCarbon->isSunday()) {
        $firstCarbon = $firstCarbon->addDay();
    }

    $firstDate = $firstCarbon->format('Y-m-d');

    $response = followingRedirects()->post('/inquire', [
        'name' => 'Maria Clara',
        'email' => 'maria@example.com',
        'phone' => '09181234567',
        'address' => 'Morong, Rizal',
        'city' => 'Morong',
        'services' => [$service->id],
        'first_date' => $firstDate,
        'second_date' => null,
        'preferred_time' => 'morning',
        'job_description' => 'Pipe leak repair.',
    ]);

    $response
        ->assertOk()
        ->assertSee('data-test="inquiry-submitted-modal"', false)
        ->assertSee('Inquiry Received!')
        ->assertSee('Maria Clara')
        ->assertSee('maria@example.com')
        ->assertSee('Plumbing');

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        return $mail->hasTo('maria@example.com')
            && $mail->appointment === null;
    });
});

test('all email mailables and auth notifications implement ShouldQueue', function () {
    expect(is_subclass_of(BookingUpdateMail::class, ShouldQueue::class))->toBeTrue();
    expect(is_subclass_of(AppointmentReminderMail::class, ShouldQueue::class))->toBeTrue();
    expect(is_subclass_of(QueuedVerifyEmail::class, ShouldQueue::class))->toBeTrue();
    expect(is_subclass_of(QueuedResetPassword::class, ShouldQueue::class))->toBeTrue();
});
