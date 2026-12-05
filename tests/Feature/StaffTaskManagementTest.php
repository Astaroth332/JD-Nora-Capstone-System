<?php

use App\Mail\BookingUpdateMail;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\InquiryNote;
use App\Models\Service;
use App\Models\User;
use App\Notifications\BookingActivityNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('only verified staff can access task management', function () {
    get(route('tasks'))
        ->assertRedirect(route('login'));

    $unverifiedStaff = User::factory()->unverified()->create(['role' => 'staff']);
    actingAs($unverifiedStaff)
        ->get(route('tasks'))
        ->assertRedirect(route('verification.notice'));

    $admin = User::factory()->admin()->create();
    actingAs($admin)
        ->get(route('tasks'))
        ->assertForbidden();

    $staff = User::factory()->create(['role' => 'staff']);
    actingAs($staff)
        ->get(route('tasks'))
        ->assertOk()
        ->assertSee('Task Management')
        ->assertDontSee('Appointment Management');
});

test('staff only see their own assigned inquiries, can inspect details with tel call link, and cannot touch other staff tasks', function () {
    $staffA = User::factory()->create(['fname' => 'Marco', 'lname' => 'Reyes', 'role' => 'staff']);
    $staffB = User::factory()->create(['fname' => 'Leo', 'lname' => 'Cruz', 'role' => 'staff']);
    $service = Service::factory()->create(['service_name' => 'CCTV Installation']);

    $clientA = Client::factory()->create([
        'name' => 'Elena Santos',
        'phone' => '0917-555-0101',
        'email' => 'elena@example.com',
        'address' => '123 Mabini St, Morong',
    ]);
    $inquiryA = Inquiry::factory()->for($clientA)->create([
        'city' => 'Morong',
        'job_description' => 'Install 4 outdoor CCTV cameras',
        'status' => 'confirmed',
    ]);
    $inquiryA->services()->sync([$service->id]);

    $taskA = Appointment::factory()->for($clientA)->for($inquiryA)->create([
        'user_id' => $staffA->id,
        'scheduled_date' => '2026-12-10',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);
    $taskA->services()->sync([$service->id]);

    $clientB = Client::factory()->create(['name' => 'Other Client']);
    $inquiryB = Inquiry::factory()->for($clientB)->create(['city' => 'Tanay', 'status' => 'confirmed']);
    $taskB = Appointment::factory()->for($clientB)->for($inquiryB)->create([
        'user_id' => $staffB->id,
        'status' => 'ongoing',
    ]);

    actingAs($staffA);

    Livewire::test('pages::tasks')
        ->assertSee('Elena Santos')
        ->assertDontSee('Other Client')
        ->call('viewTask', $taskA->id)
        ->assertSet('showDetailsModal', true)
        ->assertSee('tel:09175550101')
        ->assertSee('123 Mabini St, Morong')
        ->assertSee('Install 4 outdoor CCTV cameras')
        ->assertSee('Awaiting Admin dispatch (Ongoing)');

    Livewire::test('pages::tasks')
        ->call('viewTask', $taskB->id)
        ->assertForbidden();

    Livewire::test('pages::tasks')
        ->call('updateTaskStatus', $taskB->id, 'completed')
        ->assertForbidden();

    Livewire::test('pages::tasks')
        ->call('openCancelModal', $taskB->id)
        ->assertForbidden();

    expect($taskB->fresh()->status)->toBe('ongoing');
});

test('staff cannot change status of pending, completed, or cancelled visits', function () {
    Mail::fake();
    Notification::fake();

    $staff = User::factory()->create(['role' => 'staff']);
    $pendingInquiry = Inquiry::factory()->create(['status' => 'confirmed']);
    $pendingTask = Appointment::factory()->for($pendingInquiry)->create([
        'client_id' => $pendingInquiry->client_id,
        'user_id' => $staff->id,
        'status' => 'pending',
    ]);

    $completedInquiry = Inquiry::factory()->create(['status' => 'confirmed']);
    $completedTask = Appointment::factory()->for($completedInquiry)->create([
        'client_id' => $completedInquiry->client_id,
        'user_id' => $staff->id,
        'status' => 'completed',
    ]);

    actingAs($staff);

    Livewire::test('pages::tasks')
        ->call('updateTaskStatus', $pendingTask->id, 'quoted')
        ->call('updateTaskStatus', $pendingTask->id, 'completed')
        ->call('openCancelModal', $pendingTask->id)
        ->assertSet('showCancelModal', false)
        ->call('updateTaskStatus', $completedTask->id, 'quoted')
        ->call('openCancelModal', $completedTask->id)
        ->assertSet('showCancelModal', false);

    expect($pendingTask->fresh()->status)->toBe('pending');
    expect($completedTask->fresh()->status)->toBe('completed');
    Mail::assertNothingQueued();
    Notification::assertNothingSent();
});

test('staff can mark dispatched ongoing visits as quoted and completed, notifying admins and emailing the client', function () {
    Mail::fake();
    Notification::fake();

    $admin = User::factory()->admin()->create(['is_active' => true]);
    $staff = User::factory()->create(['fname' => 'Dante', 'lname' => 'Morales', 'role' => 'staff', 'is_active' => true]);
    $service = Service::factory()->create(['service_name' => 'Electrical Services']);

    $client = Client::factory()->create(['name' => 'Rosa Mendoza', 'email' => 'rosa@example.com']);
    $inquiry = Inquiry::factory()->for($client)->create(['status' => 'confirmed']);
    $inquiry->services()->sync([$service->id]);

    $task = Appointment::factory()->for($client)->for($inquiry)->create([
        'user_id' => $staff->id,
        'status' => 'ongoing',
        'scheduled_date' => '2026-12-12',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
    ]);
    $task->services()->sync([$service->id]);

    actingAs($staff);

    $component = Livewire::test('pages::tasks')
        ->call('viewTask', $task->id)
        ->call('updateTaskStatus', $task->id, 'quoted')
        ->assertHasNoErrors();

    expect($task->fresh()->status)->toBe('quoted');
    expect($inquiry->fresh()->status)->toBe('confirmed');

    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('rosa@example.com')
        && $mail->subjectLine === 'Booking Update — Quotation Prepared');
    Notification::assertSentTo($admin, BookingActivityNotification::class, fn (BookingActivityNotification $notification): bool => $notification->eventType === 'staff_status_updated'
        && ($notification->meta['status'] ?? null) === 'quoted');

    $component
        ->call('updateTaskStatus', $task->id, 'completed')
        ->assertHasNoErrors();

    expect($task->fresh()->status)->toBe('completed');
    expect($inquiry->fresh()->status)->toBe('confirmed');

    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('rosa@example.com')
        && $mail->subjectLine === 'Booking Update — Visit Completed');
    Notification::assertSentTo($admin, BookingActivityNotification::class, fn (BookingActivityNotification $notification): bool => $notification->eventType === 'staff_status_updated'
        && ($notification->meta['status'] ?? null) === 'completed');
});

test('staff cancelling an ongoing visit requires a reason, logs it as an inquiry note, syncs inquiry, and notifies admin and client', function () {
    Mail::fake();
    Notification::fake();

    $admin = User::factory()->admin()->create(['is_active' => true]);
    $staff = User::factory()->create(['fname' => 'Rico', 'lname' => 'Lim', 'role' => 'staff', 'is_active' => true]);

    $client = Client::factory()->create(['name' => 'Noel Cruz', 'email' => 'noel@example.com']);
    $inquiry = Inquiry::factory()->for($client)->create(['status' => 'confirmed']);
    $task = Appointment::factory()->for($client)->for($inquiry)->create([
        'user_id' => $staff->id,
        'status' => 'ongoing',
    ]);

    actingAs($staff);

    $component = Livewire::test('pages::tasks')
        ->call('openCancelModal', $task->id)
        ->assertSet('showCancelModal', true)
        ->set('cancellationReason', 'abc')
        ->call('confirmCancelTask')
        ->assertHasErrors(['cancellationReason']);

    expect($task->fresh()->status)->toBe('ongoing');

    $component
        ->set('cancellationReason', 'Client was not on-site after three phone calls.')
        ->call('confirmCancelTask')
        ->assertHasNoErrors()
        ->assertSet('showCancelModal', false);

    expect($task->fresh()->status)->toBe('cancelled');
    expect($inquiry->fresh()->status)->toBe('cancelled');

    $savedNote = InquiryNote::query()->where('appointment_id', $task->id)->first();
    expect($savedNote)->not->toBeNull();
    expect($savedNote->user_id)->toBe($staff->id);
    expect($savedNote->note)->toContain('[Cancellation Reason] Client was not on-site after three phone calls.');

    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('noel@example.com')
        && $mail->subjectLine === 'Booking Update — Visit Cancelled');
    Notification::assertSentTo($admin, BookingActivityNotification::class, fn (BookingActivityNotification $notification): bool => $notification->eventType === 'staff_status_updated'
        && str_contains($notification->message, 'Client was not on-site after three phone calls.'));
});

test('staff can add internal inquiry notes that notify admins and appear in both staff and admin modals', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create(['fname' => 'John', 'lname' => 'Nora', 'is_active' => true]);
    $staff = User::factory()->create(['fname' => 'Carlo', 'lname' => 'Vega', 'role' => 'staff', 'is_active' => true]);

    $client = Client::factory()->create(['name' => 'Liza Bautista']);
    $inquiry = Inquiry::factory()->for($client)->create(['status' => 'confirmed']);
    $task = Appointment::factory()->for($client)->for($inquiry)->create([
        'user_id' => $staff->id,
        'status' => 'ongoing',
    ]);

    actingAs($staff);

    Livewire::test('pages::tasks')
        ->call('viewTask', $task->id)
        ->set('newNote', 'ok')
        ->call('addNote')
        ->assertHasErrors(['newNote'])
        ->set('newNote', 'Measured 18m cable run needed and client requested weatherproof conduit.')
        ->call('addNote')
        ->assertHasNoErrors()
        ->assertSet('newNote', '')
        ->assertSee('Measured 18m cable run needed and client requested weatherproof conduit.');

    expect(InquiryNote::query()->where('inquiry_id', $inquiry->id)->count())->toBe(1);

    Notification::assertSentTo($admin, BookingActivityNotification::class, fn (BookingActivityNotification $notification): bool => $notification->eventType === 'staff_inquiry_note'
        && str_contains($notification->message, 'Measured 18m cable run needed'));

    // Admin sees the staff note inside Appointment Details and can add an admin note too
    actingAs($admin);

    Livewire::test('pages::appointments')
        ->call('viewAppointment', $task->id)
        ->assertSee('Measured 18m cable run needed and client requested weatherproof conduit.')
        ->assertSee('Carlo Vega')
        ->set('adminNote', 'Quotation prepared and ready for client review.')
        ->call('addAdminNote')
        ->assertHasNoErrors()
        ->assertSee('Quotation prepared and ready for client review.');

    expect(InquiryNote::query()->where('appointment_id', $task->id)->count())->toBe(2);
});
