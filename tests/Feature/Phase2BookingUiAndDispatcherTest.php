<?php

use App\Ai\Agents\BookingAssistant;
use App\Mail\BookingUpdateMail;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\User;
use App\Notifications\BookingActivityNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Ai\Prompts\AgentPrompt;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('livewire client inquiry form stays clean without availability noise and commits 1 visit on submit', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));
    Mail::fake();
    Notification::fake();

    $admin = User::factory()->admin()->create(['is_active' => true]);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation', 'is_active' => true]);
    $electrical = Service::factory()->create(['service_name' => 'Electrical Services', 'is_active' => true]);

    $multiStaff = User::factory()->create([
        'fname' => 'Marco',
        'lname' => 'Dela Vega',
        'role' => 'staff',
        'status' => 'available',
        'is_active' => true,
    ]);
    $multiStaff->services()->sync([$solar->id, $electrical->id]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$solar->id, $electrical->id],
                    'status' => 'pending',
                    'staff_id' => $multiStaff->id,
                    'scheduled_date' => '2026-12-02',
                    'period' => 'afternoon',
                ],
            ],
            'ai_reasoning' => 'Marco handles both Solar Installation and Electrical Services on Dec 2 Afternoon.',
            'email_summary' => 'Both requested services have been confirmed in a single afternoon visit.',
        ],
    ]);

    $component = Livewire::test('client.inquiry-form')
        ->set('city', 'Morong')
        ->set('selectedServices', [$solar->id, $electrical->id])
        ->set('firstDate', '2026-12-02')
        ->set('preferredTime', 'afternoon')
        ->assertDontSee('Fully Booked')
        ->assertDontSee('Specialist Being Arranged')
        ->assertDontSee('Prefer 1 Appointment Instead?');

    // UI interaction alone NEVER invokes BookingAssistant
    BookingAssistant::assertNeverPrompted();

    // Submit fires BookingCommitService (1 AI call), combined email, and admin/staff notifications
    $component
        ->set('name', 'Elena Santos')
        ->set('email', 'elena@example.com')
        ->set('phone', '09171112233')
        ->set('address', '12 Rizal Ave, Brgy. San Pedro')
        ->set('jobDescription', 'Solar + panel rewiring inspection.')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('showConfirmationModal', true)
        ->assertSee('Inquiry Submitted!')
        ->assertSee('Check your email (elena@example.com) for more information and to view your scheduled date(s).')
        ->assertDontSee('Wednesday, December 2, 2026')
        ->assertDontSee('Confirmed Visits')
        ->assertDontSee('Manage Bookings & Choose Date');

    BookingAssistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains('Morong'));

    $createdInquiry = Inquiry::where('city', 'Morong')->whereHas('client', fn ($q) => $q->where('email', 'elena@example.com'))->firstOrFail();

    expect($createdInquiry->appointments()->count())->toBe(1);
    expect($createdInquiry->appointments()->first()->booking_source)->toBe('ai');

    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('elena@example.com')
        && $mail->singleVisitSuggestions === []);
    Notification::assertSentTo($admin, BookingActivityNotification::class);
    Notification::assertSentTo($multiStaff, BookingActivityNotification::class);

    Carbon::setTestNow();
});

test('confirmation email includes Prefer 1 Appointment Instead and reason when cross-city cap prevents 1st choice, and omits it when no staff holds all skills', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));
    Mail::fake();
    Notification::fake();

    $solar = Service::factory()->create(['service_name' => 'Solar Installation', 'is_active' => true]);
    $electrical = Service::factory()->create(['service_name' => 'Electrical Services', 'is_active' => true]);
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing', 'is_active' => true]);

    $multiStaff = User::factory()->create([
        'fname' => 'Marco',
        'lname' => 'Dela Vega',
        'role' => 'staff',
        'status' => 'available',
        'is_active' => true,
    ]);
    $multiStaff->services()->sync([$solar->id, $electrical->id]);

    $plumber = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $plumber->services()->sync([$plumbing->id]);

    // Dec 2 (Wed) Morning already has a cross-city visit in Tanay -> Morong Choice 1 cannot pair in that window.
    $tanayInquiry = Inquiry::factory()->create(['city' => 'Tanay']);
    Appointment::factory()->for($tanayInquiry)->create([
        'client_id' => $tanayInquiry->client_id,
        'user_id' => $multiStaff->id,
        'scheduled_date' => '2026-12-02',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$solar->id, $electrical->id],
                    'status' => 'unassigned',
                    'staff_id' => null,
                    'scheduled_date' => null,
                    'period' => null,
                ],
            ],
            'ai_reasoning' => 'Multi-skilled specialist reached cross-city limit on Choice 1 morning.',
            'email_summary' => 'Please check the suggested open dates in your email.',
        ],
    ]);

    Livewire::test('client.inquiry-form')
        ->set('name', 'Nico Reyes')
        ->set('email', 'nico@example.com')
        ->set('phone', '09172223344')
        ->set('city', 'Morong')
        ->set('address', '88 National Hwy')
        ->set('selectedServices', [$solar->id, $electrical->id])
        ->set('firstDate', '2026-12-02')
        ->set('preferredTime', 'morning')
        ->set('jobDescription', 'Combined inspection.')
        ->call('submit')
        ->assertHasNoErrors();

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        $mail->assertSeeInHtml('Prefer 1 Appointment Instead?');
        $mail->assertSeeInHtml('capped for another city in that arrival window');
        $mail->assertSeeInHtml('Wed, Dec 2, 2026');
        $mail->assertSeeInHtml('Afternoon (1:00 PM – 5:00 PM)');

        $mail->assertSeeInText('PREFER 1 APPOINTMENT INSTEAD?');
        $mail->assertSeeInText('Wed, Dec 2, 2026');

        return $mail->hasTo('nico@example.com')
            && count($mail->singleVisitSuggestions) > 0
            && filled($mail->singleVisitReason);
    });

    // When requesting Solar + Plumbing (no single staff holds both), do NOT send false 1-appointment suggestions.
    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$solar->id],
                    'status' => 'unassigned',
                    'staff_id' => null,
                    'scheduled_date' => null,
                    'period' => null,
                ],
                [
                    'service_ids' => [$plumbing->id],
                    'status' => 'pending',
                    'staff_id' => $plumber->id,
                    'scheduled_date' => '2026-12-02',
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Split across specialists.',
            'email_summary' => 'Plumbing is confirmed while Solar awaits date selection.',
        ],
    ]);

    Livewire::test('client.inquiry-form')
        ->set('name', 'Bela Cruz')
        ->set('email', 'bela@example.com')
        ->set('phone', '09173334455')
        ->set('city', 'Morong')
        ->set('address', '10 Market St')
        ->set('selectedServices', [$solar->id, $plumbing->id])
        ->set('firstDate', '2026-12-02')
        ->set('preferredTime', 'morning')
        ->set('jobDescription', 'Solar + pipe repair.')
        ->call('submit')
        ->assertHasNoErrors();

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        if (! $mail->hasTo('bela@example.com')) {
            return false;
        }

        $mail->assertDontSeeInHtml('Prefer 1 Appointment Instead?');
        $mail->assertDontSeeInText('PREFER 1 APPOINTMENT INSTEAD?');

        return $mail->singleVisitSuggestions === [];
    });

    Carbon::setTestNow();
});

test('confirmation email hides single-visit suggestions when split specialists arrive on the same date and window, but shows them when split across different slots', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));
    Mail::fake();
    Notification::fake();

    $carpentry = Service::factory()->create(['service_name' => 'Carpentry & Fit-Out Works']);
    $metal = Service::factory()->create(['service_name' => 'Metal Fabrications & Artistry']);

    $cedrick = User::factory()->create(['fname' => 'Cedrick', 'lname' => 'Doe', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $cedrick->services()->sync([$carpentry->id, $metal->id]);

    $lenard = User::factory()->create(['fname' => 'Lenard', 'lname' => 'Doe', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $lenard->services()->sync([$carpentry->id]);

    $loid = User::factory()->create(['fname' => 'Loid', 'lname' => 'Doe', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $loid->services()->sync([$metal->id]);

    // Cedrick is already booked in Morong on Dec 7 Morning so Tanay cannot pair with him on that slot.
    $morongInquiry = Inquiry::factory()->create(['city' => 'Morong']);
    Appointment::factory()->for($morongInquiry)->create([
        'client_id' => $morongInquiry->client_id,
        'user_id' => $cedrick->id,
        'scheduled_date' => '2026-12-07',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    // 1. Both single-skill specialists arrive on the SAME date & arrival window (Dec 7 Morning) -> NO "Prefer 1 Appointment Instead?" box
    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$carpentry->id],
                    'status' => 'pending',
                    'staff_id' => $lenard->id,
                    'scheduled_date' => '2026-12-07',
                    'period' => 'morning',
                ],
                [
                    'service_ids' => [$metal->id],
                    'status' => 'pending',
                    'staff_id' => $loid->id,
                    'scheduled_date' => '2026-12-07',
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Both single-skill specialists are free on Dec 7 Morning.',
            'email_summary' => 'Your carpentry and metal fabrication specialists are scheduled for Dec 7 Morning.',
        ],
    ]);

    Livewire::test('client.inquiry-form')
        ->set('name', 'Same Slot Client')
        ->set('email', 'sameslot@example.com')
        ->set('phone', '09174445566')
        ->set('city', 'Tanay')
        ->set('address', '12 Rizal Ave')
        ->set('selectedServices', [$carpentry->id, $metal->id])
        ->set('firstDate', '2026-12-07')
        ->set('preferredTime', 'morning')
        ->set('jobDescription', 'Gate and cabinet fitting.')
        ->call('submit')
        ->assertHasNoErrors();

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        if (! $mail->hasTo('sameslot@example.com')) {
            return false;
        }

        $mail->assertDontSeeInHtml('Prefer 1 Appointment Instead?');
        $mail->assertDontSeeInText('PREFER 1 APPOINTMENT INSTEAD?');

        return $mail->singleVisitSuggestions === [] && $mail->singleVisitReason === null;
    });

    // 2. Specialists split across DIFFERENT arrival windows/dates -> SHOULD show "Prefer 1 Appointment Instead?"
    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$carpentry->id],
                    'status' => 'pending',
                    'staff_id' => $lenard->id,
                    'scheduled_date' => '2026-12-07',
                    'period' => 'morning',
                ],
                [
                    'service_ids' => [$metal->id],
                    'status' => 'pending',
                    'staff_id' => $loid->id,
                    'scheduled_date' => '2026-12-08',
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Split across Dec 7 Morning and Dec 8 Morning.',
            'email_summary' => 'Your visits are scheduled across two dates.',
        ],
    ]);

    Livewire::test('client.inquiry-form')
        ->set('name', 'Split Dates Client')
        ->set('email', 'splitdates@example.com')
        ->set('phone', '09175556677')
        ->set('city', 'Tanay')
        ->set('address', '34 Rizal Ave')
        ->set('selectedServices', [$carpentry->id, $metal->id])
        ->set('firstDate', '2026-12-07')
        ->set('secondDate', '2026-12-08')
        ->set('preferredTime', 'morning')
        ->set('jobDescription', 'Gate and cabinet fitting across two dates.')
        ->call('submit')
        ->assertHasNoErrors();

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        if (! $mail->hasTo('splitdates@example.com')) {
            return false;
        }

        $mail->assertSeeInHtml('Prefer 1 Appointment Instead?');
        $mail->assertSeeInText('PREFER 1 APPOINTMENT INSTEAD?');

        return count($mail->singleVisitSuggestions) > 0 && filled($mail->singleVisitReason);
    });

    // 3. Single-service unassigned booking shows "Next Available Dates" instead of "Prefer 1 Appointment Instead?"
    $solar = Service::factory()->create(['service_name' => 'Solar Installation', 'is_active' => true]);
    $michael = User::factory()->create(['fname' => 'Michael', 'lname' => 'Doe', 'role' => 'staff', 'status' => 'available']);
    $michael->services()->sync([$solar->id]);

    for ($i = 0; $i < 2; $i++) {
        $antipoloInquiry = Inquiry::factory()->create(['city' => 'Antipolo', 'status' => 'confirmed']);
        Appointment::factory()->for($antipoloInquiry)->create([
            'client_id' => $antipoloInquiry->client_id,
            'user_id' => $michael->id,
            'scheduled_date' => '2026-12-05',
            'start_time' => '13:00:00',
            'end_time' => '17:00:00',
            'status' => 'pending',
        ]);
    }

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$solar->id],
                    'status' => 'unassigned',
                    'staff_id' => null,
                    'scheduled_date' => null,
                    'period' => null,
                ],
            ],
            'ai_reasoning' => 'Solar technician already reached 2 visits in Antipolo on Dec 5 afternoon.',
            'email_summary' => 'Our solar specialist is fully booked on your preferred slot.',
        ],
    ]);

    Livewire::test('client.inquiry-form')
        ->set('name', 'Single Service Unassigned Client')
        ->set('email', 'singleunassigned@example.com')
        ->set('phone', '09178889900')
        ->set('city', 'Antipolo')
        ->set('address', '55 Sumulong Hwy')
        ->set('selectedServices', [$solar->id])
        ->set('firstDate', '2026-12-05')
        ->set('preferredTime', 'afternoon')
        ->set('jobDescription', 'Roof solar inspection.')
        ->call('submit')
        ->assertHasNoErrors();

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        if (! $mail->hasTo('singleunassigned@example.com')) {
            return false;
        }

        $mail->assertSeeInHtml('Next Available Dates');
        $mail->assertSeeInHtml('Your preferred arrival window is already at capacity.');
        $mail->assertDontSeeInHtml('Prefer 1 Appointment Instead?');

        $mail->assertSeeInText('NEXT AVAILABLE DATES:');
        $mail->assertDontSeeInText('PREFER 1 APPOINTMENT INSTEAD?');

        return count($mail->singleVisitSuggestions) > 0;
    });

    Carbon::setTestNow();
});

test('combined BookingUpdateMail renders summary, confirmed visits, unassigned action items, and single signed CTA in HTML and text', function () {
    $client = Client::factory()->create(['name' => 'Carlos Mendez', 'email' => 'carlos@example.com']);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);
    $staff = User::factory()->create(['fname' => 'Ramon', 'lname' => 'Reyes', 'role' => 'staff']);

    $inquiry = Inquiry::factory()->for($client)->create(['city' => 'Morong']);
    $inquiry->services()->sync([$solar->id, $cctv->id]);

    $confirmed = Appointment::factory()->for($client)->for($inquiry)->create([
        'user_id' => $staff->id,
        'scheduled_date' => '2026-12-10',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
        'booking_source' => 'ai',
    ]);
    $confirmed->services()->sync([$solar->id]);

    $unassigned = Appointment::factory()->for($client)->for($inquiry)->unassigned()->create([
        'booking_source' => 'ai',
    ]);
    $unassigned->services()->sync([$cctv->id]);

    $mailable = new BookingUpdateMail(
        client: $client,
        inquiry: $inquiry,
        appointment: $confirmed,
        manageUrl: $inquiry->manageUrl(),
        emailSummary: 'Solar inspection is confirmed while CCTV awaits your open date selection.',
    );

    expect($mailable->envelope()->subject)->toBe('Booking Update — Confirmed Visits & Action Required');

    $mailable->assertSeeInHtml('Solar inspection is confirmed while CCTV awaits your open date selection.');
    $mailable->assertSeeInHtml('Confirmed Visits');
    $mailable->assertSeeInHtml('8:00 AM');
    $mailable->assertDontSeeInHtml('Ramon Reyes');
    $mailable->assertSeeInHtml('Action Required');
    $mailable->assertSeeInHtml('CCTV Installation');
    $mailable->assertSeeInHtml('Manage Bookings & Choose Date');

    $mailable->assertSeeInText('CONFIRMED VISITS:');
    $mailable->assertSeeInText('ACTION REQUIRED');
    $mailable->assertDontSeeInText('Ramon Reyes');
    $mailable->assertSeeInText('Manage Bookings & Choose Date:');
});

test('signed-URL manage page renders state-aware cards, updates unassigned visit in place respecting same-city limits, and enforces per-card cutoff', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));
    Mail::fake();
    Notification::fake();

    $admin = User::factory()->admin()->create(['is_active' => true]);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing']);

    $solarStaff = User::factory()->create(['fname' => 'Lester', 'lname' => 'Cruz', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $solarStaff->services()->sync([$solar->id]);

    $plumber = User::factory()->create(['fname' => 'Noel', 'lname' => 'Garcia', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $plumber->services()->sync([$plumbing->id]);

    $client = Client::factory()->create(['name' => 'Patricia Lim', 'email' => 'patricia@example.com']);
    $inquiry = Inquiry::factory()->for($client)->create(['city' => 'Morong', 'status' => 'pending']);
    $inquiry->services()->sync([$solar->id, $plumbing->id]);

    // Scheduled visit within 24h cutoff (Dec 2 morning = 24h away from Dec 1 08:00 -> locked)
    $lockedSolarVisit = Appointment::factory()->for($client)->for($inquiry)->create([
        'user_id' => $solarStaff->id,
        'scheduled_date' => '2026-12-02',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);
    $lockedSolarVisit->services()->sync([$solar->id]);

    // Unassigned plumbing visit (no cutoff, client can pick an open date)
    $unassignedPlumbingVisit = Appointment::factory()->for($client)->for($inquiry)->unassigned()->create();
    $unassignedPlumbingVisit->services()->sync([$plumbing->id]);

    // Block Dec 3 Morning in Tanay (cross-city -> unavailable for Morong), leave Dec 4 Morning in Morong with 1 Morong visit (same-city pair!)
    $tanayInquiry = Inquiry::factory()->create(['city' => 'Tanay']);
    Appointment::factory()->for($tanayInquiry)->create([
        'client_id' => $tanayInquiry->client_id,
        'user_id' => $plumber->id,
        'scheduled_date' => '2026-12-03',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $morongPeerInquiry = Inquiry::factory()->create(['city' => 'Morong']);
    Appointment::factory()->for($morongPeerInquiry)->create([
        'client_id' => $morongPeerInquiry->client_id,
        'user_id' => $plumber->id,
        'scheduled_date' => '2026-12-04',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $signedUrl = $inquiry->manageUrl();
    get($signedUrl)
        ->assertOk()
        ->assertDontSee('Lester Cruz')
        ->assertSee('Solar Installation')
        ->assertSee('Choose Available Date')
        ->assertSee('Locked inside 24-hour cutoff window.');

    // Attempting to pick blocked cross-city Dec 3 Morning fails cleanly
    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->call('openChooseDateModal', $unassignedPlumbingVisit->id)
        ->set('newDate', '2026-12-03')
        ->set('newPeriod', 'morning')
        ->call('reschedule')
        ->assertHasErrors(['reschedule']);

    expect($unassignedPlumbingVisit->fresh()->status)->toBe('unassigned');

    // Picking same-city pairable Dec 4 Morning succeeds, updating the EXACT same row in place
    $originalCount = Appointment::where('inquiry_id', $inquiry->id)->count();

    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->call('openChooseDateModal', $unassignedPlumbingVisit->id)
        ->set('newDate', '2026-12-04')
        ->set('newPeriod', 'morning')
        ->call('reschedule')
        ->assertHasNoErrors();

    $unassignedPlumbingVisit->refresh();

    expect(Appointment::where('inquiry_id', $inquiry->id)->count())->toBe($originalCount);
    expect($unassignedPlumbingVisit->status)->toBe('pending');
    expect($unassignedPlumbingVisit->user_id)->toBe($plumber->id);
    expect($unassignedPlumbingVisit->scheduled_date->toDateString())->toBe('2026-12-04');
    expect($unassignedPlumbingVisit->start_time)->toBe('08:00:00');

    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('patricia@example.com'));
    Notification::assertSentTo($plumber, BookingActivityNotification::class);
    Notification::assertSentTo($admin, BookingActivityNotification::class);

    Carbon::setTestNow();
});

test('signed-URL manage page hides date picker and displays arranging-specialist notice when zero active staff hold service skill', function () {
    $fabrication = Service::factory()->create(['service_name' => 'Custom Steel Fabrication']);
    $client = Client::factory()->create(['name' => 'Mark Anthony']);
    $inquiry = Inquiry::factory()->for($client)->create(['city' => 'Binangonan']);
    $inquiry->services()->sync([$fabrication->id]);

    $unassigned = Appointment::factory()->for($client)->for($inquiry)->unassigned()->create();
    $unassigned->services()->sync([$fabrication->id]);

    get($inquiry->manageUrl())
        ->assertOk()
        ->assertDontSee('Choose Available Date')
        ->assertSee('Our team is arranging a qualified specialist for this service and will email you as soon as dates open.');
});

test('admin appointments modal hides backend AI reasoning, supports unassigned actions, and enforces dispatcher override confirmation', function () {
    Mail::fake();
    Notification::fake();
    Log::spy();

    $admin = User::factory()->admin()->create(['is_active' => true]);
    $staff = User::factory()->create(['fname' => 'Dante', 'lname' => 'Morales', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $service = Service::factory()->create(['service_name' => 'CCTV Installation']);
    $staff->services()->sync([$service->id]);

    $aiClient = Client::factory()->create(['name' => 'AI Client', 'email' => 'aiclient@example.com']);
    $aiInquiry = Inquiry::factory()->for($aiClient)->create(['city' => 'Morong']);
    $aiAppointment = Appointment::factory()->for($aiClient)->for($aiInquiry)->unassigned()->create([
        'booking_source' => 'ai',
        'ai_reasoning' => 'No qualified CCTV specialist free on preferred slots; marked unassigned.',
    ]);
    $aiAppointment->services()->sync([$service->id]);

    // Existing visit for Dante on Dec 10 Morning in Tanay (will trigger Dispatcher Override warning)
    $existingInquiry = Inquiry::factory()->create(['city' => 'Tanay']);
    Appointment::factory()->for($existingInquiry)->create([
        'client_id' => $existingInquiry->client_id,
        'user_id' => $staff->id,
        'scheduled_date' => '2026-12-10',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    actingAs($admin);

    // 1. View details keeps backend AI source/reasoning hidden from the UI
    $component = Livewire::test('pages::appointments')
        ->call('viewAppointment', $aiAppointment->id)
        ->assertSet('showDetailsModal', true)
        ->assertSee('AI Client')
        ->assertDontSee('Booking Intelligence')
        ->assertDontSee('Booked by AI Assistant')
        ->assertDontSee('Booked via PHP Fallback')
        ->assertDontSee('No qualified CCTV specialist free on preferred slots; marked unassigned.');

    // 2. Send Date-Selection Reminder Email queues email with Signed URL
    $component
        ->call('sendDateSelectionReminder', $aiAppointment->id);

    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('aiclient@example.com')
        && $mail->isDateReminder === true
        && str_contains((string) $mail->manageUrl, '/inquiry/'.$aiInquiry->id.'/manage'));

    // 3. Dispatcher Override: assigning Dante to Dec 10 Morning warns and refuses without confirmation
    $component
        ->call('openManualAssignModal', $aiAppointment->id)
        ->set('assignStaffId', (string) $staff->id)
        ->set('assignDate', '2026-12-10')
        ->set('assignPeriod', 'morning')
        ->assertSet('overrideConflictCount', 1)
        ->assertSee('This staff member already has 1 visit(s) in this window. Confirm override?')
        ->call('saveManualAssignment')
        ->assertHasErrors(['confirmDispatcherOverride']);

    expect($aiAppointment->fresh()->status)->toBe('unassigned');

    // 4. Checking confirmation commits assignment, flips unassigned -> pending, logs override, notifies client & staff
    $component
        ->set('confirmDispatcherOverride', true)
        ->call('saveManualAssignment')
        ->assertHasNoErrors()
        ->assertSet('showAssignModal', false);

    $aiAppointment->refresh();
    expect($aiAppointment->status)->toBe('pending');
    expect($aiAppointment->user_id)->toBe($staff->id);
    expect($aiAppointment->scheduled_date->toDateString())->toBe('2026-12-10');
    expect($aiInquiry->fresh()->status)->toBe('confirmed');

    Log::shouldHaveReceived('warning')->once();
    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('aiclient@example.com') && ! $mail->isDateReminder);
    Notification::assertSentTo($staff, BookingActivityNotification::class);
});

test('notification bell shows unread booking notifications and marks them read', function () {
    $admin = User::factory()->admin()->create(['is_active' => true]);

    $admin->notify(new BookingActivityNotification(
        title: 'New Booking Submitted',
        message: 'Elena submitted Inquiry #10 with 1 visit.',
        eventType: 'new_booking',
        inquiryId: 10,
    ));

    actingAs($admin);

    $notification = $admin->notifications()->firstOrFail();

    $component = Livewire::test('notification-bell')
        ->assertSee('New Booking Submitted')
        ->assertSee('1');

    expect($component->instance()->unreadCount)->toBe(1);

    $component
        ->call('markAsRead', $notification->id);

    expect($component->instance()->unreadCount)->toBe(0);
    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('inline assign shows skill mismatch warning modal when staff lacks required skill and commits only after confirmation', function () {
    Mail::fake();
    Notification::fake();
    Log::spy();

    $admin = User::factory()->admin()->create(['is_active' => true]);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing']);

    $plumber = User::factory()->create([
        'fname' => 'Rico',
        'lname' => 'Santos',
        'role' => 'staff',
        'status' => 'available',
        'is_active' => true,
    ]);
    $plumber->services()->sync([$plumbing->id]);

    $client = Client::factory()->create(['name' => 'Gina Reyes', 'email' => 'gina@example.com']);
    $inquiry = Inquiry::factory()->for($client)->create(['city' => 'Morong', 'status' => 'pending']);
    $inquiry->services()->sync([$solar->id]);

    $appointment = Appointment::factory()->for($client)->for($inquiry)->create([
        'user_id' => null,
        'scheduled_date' => '2026-12-12',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);
    $appointment->services()->sync([$solar->id]);

    actingAs($admin);

    // 1. Selecting a staff without Solar skill opens the warning modal instead of saving immediately
    $component = Livewire::test('pages::appointments')
        ->call('assignStaff', $appointment->id, (string) $plumber->id)
        ->assertSet('showSkillWarningModal', true)
        ->assertSee('Staff Missing Required Skill')
        ->assertSee('Solar Installation')
        ->assertSee('Plumbing');

    expect($appointment->fresh()->user_id)->toBeNull();
    expect($appointment->fresh()->status)->toBe('pending');
    Mail::assertNothingQueued();

    // 2. Cancelling closes the warning modal and leaves the appointment unassigned
    $component
        ->call('cancelSkillWarning')
        ->assertSet('showSkillWarningModal', false);

    expect($appointment->fresh()->user_id)->toBeNull();

    // 3. Re-triggering and clicking Assign Anyway assigns staff, flips status, logs warning, and notifies client & staff
    $component
        ->call('assignStaff', $appointment->id, (string) $plumber->id)
        ->assertSet('showSkillWarningModal', true)
        ->call('confirmSkillMismatchAssignment')
        ->assertSet('showSkillWarningModal', false);

    $appointment->refresh();
    expect($appointment->user_id)->toBe($plumber->id);
    expect($appointment->status)->toBe('pending');
    expect($inquiry->fresh()->status)->toBe('confirmed');

    Log::shouldHaveReceived('warning')->once();
    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('gina@example.com'));
    Notification::assertSentTo($plumber, BookingActivityNotification::class);
});

test('manual assign shows skill mismatch warning modal on unassigned appointment and skips warning when qualified', function () {
    Mail::fake();
    Notification::fake();
    Log::spy();

    $admin = User::factory()->admin()->create(['is_active' => true]);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing']);

    $plumber = User::factory()->create([
        'fname' => 'Toby',
        'lname' => 'Cruz',
        'role' => 'staff',
        'status' => 'available',
        'is_active' => true,
    ]);
    $plumber->services()->sync([$plumbing->id]);

    $solarSpecialist = User::factory()->create([
        'fname' => 'Lea',
        'lname' => 'Mendoza',
        'role' => 'staff',
        'status' => 'available',
        'is_active' => true,
    ]);
    $solarSpecialist->services()->sync([$solar->id]);

    $client = Client::factory()->create(['name' => 'Dino Lim', 'email' => 'dino@example.com']);
    $inquiry = Inquiry::factory()->for($client)->create(['city' => 'Morong']);

    $unassignedSolar = Appointment::factory()->for($client)->for($inquiry)->unassigned()->create();
    $unassignedSolar->services()->sync([$solar->id]);

    $qualifiedTarget = Appointment::factory()->for($client)->for($inquiry)->create([
        'user_id' => null,
        'scheduled_date' => '2026-12-14',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);
    $qualifiedTarget->services()->sync([$solar->id]);

    actingAs($admin);

    // 1. Qualified staff commits directly with zero warning modal
    Livewire::test('pages::appointments')
        ->call('assignStaff', $qualifiedTarget->id, (string) $solarSpecialist->id)
        ->assertSet('showSkillWarningModal', false);

    expect($qualifiedTarget->fresh()->user_id)->toBe($solarSpecialist->id);

    // 2. Manual assign of unqualified staff intercepts into skill warning modal, then confirms cleanly
    $component = Livewire::test('pages::appointments')
        ->call('openManualAssignModal', $unassignedSolar->id)
        ->set('assignStaffId', (string) $plumber->id)
        ->set('assignDate', '2026-12-15')
        ->set('assignPeriod', 'afternoon')
        ->assertSee('Selected staff lacks required skill(s):')
        ->call('saveManualAssignment')
        ->assertSet('showSkillWarningModal', true)
        ->assertSet('showAssignModal', false);

    expect($unassignedSolar->fresh()->status)->toBe('unassigned');

    $component
        ->call('confirmSkillMismatchAssignment')
        ->assertSet('showSkillWarningModal', false);

    $unassignedSolar->refresh();
    expect($unassignedSolar->status)->toBe('pending');
    expect($unassignedSolar->user_id)->toBe($plumber->id);
    expect($unassignedSolar->scheduled_date->toDateString())->toBe('2026-12-15');
    expect($unassignedSolar->start_time)->toBe('13:00:00');

    Log::shouldHaveReceived('warning')->once();
    Mail::assertQueued(BookingUpdateMail::class, fn (BookingUpdateMail $mail): bool => $mail->hasTo('dino@example.com'));
});
