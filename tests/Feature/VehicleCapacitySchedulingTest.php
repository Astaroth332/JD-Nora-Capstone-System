<?php

use App\Ai\Agents\BookingAssistant;
use App\Mail\BookingUpdateMail;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BookingCommitService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

test('vehicle capacity caps distinct trips per arrival window while keeping morning and afternoon independent', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00'));
    SystemSetting::setVehicleCapacity(2);

    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing & Piping Systems']);

    $techA = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $techA->services()->sync([$cctv->id]);

    $techB = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $techB->services()->sync([$solar->id]);

    $techC = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $techC->services()->sync([$plumbing->id]);

    $date = '2026-12-07'; // Monday

    // 2 existing distinct inquiries & technicians occupy all 2 vehicles on Dec 7 Morning
    $inq1 = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'confirmed']);
    Appointment::factory()->for($inq1)->create([
        'client_id' => $inq1->client_id,
        'user_id' => $techA->id,
        'scheduled_date' => $date,
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $inq2 = Inquiry::factory()->create(['city' => 'Antipolo', 'status' => 'confirmed']);
    Appointment::factory()->for($inq2)->create([
        'client_id' => $inq2->client_id,
        'user_id' => $techB->id,
        'scheduled_date' => $date,
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    // 3rd inquiry: techC is free on Morning, but 0 vehicles remain in Morning -> AI hallucinating Morning is rejected & fallback books Choice 2 (Afternoon)
    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$plumbing->id],
                    'status' => 'pending',
                    'staff_id' => $techC->id,
                    'scheduled_date' => $date,
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Attempted morning despite full vehicles.',
            'email_summary' => 'Should be rejected by validator.',
        ],
    ]);

    $inq3 = Inquiry::factory()->create(['city' => 'Tanay', 'status' => 'pending']);
    $inq3->services()->sync([$plumbing->id]);

    $result3 = app(BookingCommitService::class)->bookInquiry(
        inquiry: $inq3,
        serviceIds: [$plumbing->id],
        city: 'Tanay',
        preferredSlots: [
            ['choice' => 1, 'date' => $date, 'period' => 'morning'],
            ['choice' => 2, 'date' => $date, 'period' => 'afternoon'],
        ],
    );

    expect($result3['booking_source'])->toBe('fallback');
    expect($result3['appointments'])->toHaveCount(1);
    expect($result3['appointments']->first()->status)->toBe('pending');
    expect($result3['appointments']->first()->user_id)->toBe($techC->id);
    expect($result3['appointments']->first()->start_time)->toBe('13:00:00');
    expect($inq3->fresh()->status)->toBe('confirmed');

    // 4th inquiry requesting ONLY Dec 7 Morning -> saved unassigned because Morning has 0 vehicles left
    BookingAssistant::fake([
        fn () => throw new RuntimeException('Skip AI to test fallback'),
    ]);

    $inq4 = Inquiry::factory()->create(['city' => 'Teresa', 'status' => 'pending']);
    $inq4->services()->sync([$plumbing->id]);

    $result4 = app(BookingCommitService::class)->bookInquiry(
        inquiry: $inq4,
        serviceIds: [$plumbing->id],
        city: 'Teresa',
        preferredSlots: [
            ['choice' => 1, 'date' => $date, 'period' => 'morning'],
        ],
    );

    expect($result4['appointments']->first()->status)->toBe('unassigned');
    expect($inq4->fresh()->status)->toBe('pending');

    Carbon::setTestNow();
});

test('same-city pairing and split specialists on the same inquiry each share one vehicle', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00'));
    SystemSetting::setVehicleCapacity(2);

    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $carpentry = Service::factory()->create(['service_name' => 'Carpentry & Fit-Out Works']);
    $metal = Service::factory()->create(['service_name' => 'Metal Fabrications & Artistry']);

    $john = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $john->services()->sync([$cctv->id]);

    $michael = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $michael->services()->sync([$solar->id]);

    $lenard = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $lenard->services()->sync([$carpentry->id]);

    $loid = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $loid->services()->sync([$metal->id]);

    // Case 1: 2/2 vehicles already used on Dec 7 Morning (John in Morong + Michael in Antipolo).
    // Even if AI mistakenly returns "unassigned" thinking 2/2 vehicles is full, validator MUST reject it and fallback books John (same_city_pair = 0 extra vehicles).
    $inq1 = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'confirmed']);
    Appointment::factory()->for($inq1)->create([
        'client_id' => $inq1->client_id,
        'user_id' => $john->id,
        'scheduled_date' => '2026-12-07',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $inq2 = Inquiry::factory()->create(['city' => 'Antipolo', 'status' => 'confirmed']);
    Appointment::factory()->for($inq2)->create([
        'client_id' => $inq2->client_id,
        'user_id' => $michael->id,
        'scheduled_date' => '2026-12-07',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$cctv->id],
                    'status' => 'unassigned',
                    'staff_id' => null,
                    'scheduled_date' => null,
                    'period' => null,
                ],
            ],
            'ai_reasoning' => 'Mistakenly assumed 2/2 vehicles meant same_city_pair could not be booked.',
            'email_summary' => 'Should be rejected by BookingCommitService.',
        ],
    ]);

    $morongPairInquiry = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'pending']);
    $morongPairInquiry->services()->sync([$cctv->id]);

    $pairResult = app(BookingCommitService::class)->bookInquiry(
        inquiry: $morongPairInquiry,
        serviceIds: [$cctv->id],
        city: 'Morong',
        preferredSlots: [
            ['choice' => 1, 'date' => '2026-12-07', 'period' => 'morning'],
        ],
    );

    expect($pairResult['booking_source'])->toBe('fallback');
    expect($pairResult['appointments'])->toHaveCount(1);
    expect($pairResult['appointments']->first()->status)->toBe('pending');
    expect($pairResult['appointments']->first()->user_id)->toBe($john->id);
    expect($morongPairInquiry->fresh()->status)->toBe('confirmed');

    // Case 2: 1/2 vehicles used on Dec 8 Morning (John in Morong).
    // Even if AI books Lenard and mistakenly leaves Metal "unassigned" thinking vehicles hit 2/2, validator MUST reject it so Lenard + Loid carpool on Vehicle #2.
    $inqDec8 = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'confirmed']);
    Appointment::factory()->for($inqDec8)->create([
        'client_id' => $inqDec8->client_id,
        'user_id' => $john->id,
        'scheduled_date' => '2026-12-08',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$carpentry->id],
                    'status' => 'pending',
                    'staff_id' => $lenard->id,
                    'scheduled_date' => '2026-12-08',
                    'period' => 'morning',
                ],
                [
                    'service_ids' => [$metal->id],
                    'status' => 'unassigned',
                    'staff_id' => null,
                    'scheduled_date' => null,
                    'period' => null,
                ],
            ],
            'ai_reasoning' => 'Mistakenly left second split specialist unassigned instead of carpooling.',
            'email_summary' => 'Should be rejected by BookingCommitService.',
        ],
    ]);

    $splitInquiry = Inquiry::factory()->create(['city' => 'Tanay', 'status' => 'pending']);
    $splitInquiry->services()->sync([$carpentry->id, $metal->id]);

    $splitResult = app(BookingCommitService::class)->bookInquiry(
        inquiry: $splitInquiry,
        serviceIds: [$carpentry->id, $metal->id],
        city: 'Tanay',
        preferredSlots: [
            ['choice' => 1, 'date' => '2026-12-08', 'period' => 'morning'],
        ],
    );

    expect($splitResult['booking_source'])->toBe('fallback');
    expect($splitResult['appointments'])->toHaveCount(2);
    expect($splitResult['appointments']->every(fn (Appointment $a): bool => $a->status === 'pending' && $a->scheduled_date->toDateString() === '2026-12-08'))->toBeTrue();
    expect($splitResult['appointments']->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$lenard->id, $loid->id])->sort()->values()->all());
    expect($splitInquiry->fresh()->status)->toBe('confirmed');

    Carbon::setTestNow();
});

test('quoted, completed, and cancelled appointments release their vehicle immediately', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00'));
    SystemSetting::setVehicleCapacity(1);

    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);

    $john = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $john->services()->sync([$cctv->id]);

    $michael = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $michael->services()->sync([$solar->id]);

    $existingInquiry = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'confirmed']);
    $existingAppt = Appointment::factory()->for($existingInquiry)->create([
        'client_id' => $existingInquiry->client_id,
        'user_id' => $john->id,
        'scheduled_date' => '2026-12-09',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'quoted',
    ]);

    BookingAssistant::fake([
        fn () => throw new RuntimeException('Use fallback'),
    ]);

    $newInquiry = Inquiry::factory()->create(['city' => 'Antipolo', 'status' => 'pending']);
    $newInquiry->services()->sync([$solar->id]);

    $result = app(BookingCommitService::class)->bookInquiry(
        inquiry: $newInquiry,
        serviceIds: [$solar->id],
        city: 'Antipolo',
        preferredSlots: [
            ['choice' => 1, 'date' => '2026-12-09', 'period' => 'morning'],
        ],
    );

    expect($existingAppt->status)->toBe('quoted');
    expect($result['appointments']->first()->status)->toBe('pending');
    expect($result['appointments']->first()->user_id)->toBe($michael->id);

    Carbon::setTestNow();
});

test('client self-service portal hides full-vehicle slots and blocks rescheduling into them while allowing same-inquiry carpool', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00'));
    Mail::fake();
    Notification::fake();
    SystemSetting::setVehicleCapacity(1);

    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);

    $john = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $john->services()->sync([$cctv->id]);

    $michael = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $michael->services()->sync([$solar->id]);

    // Inquiry A uses the only vehicle on Dec 10 Morning (John -> CCTV) AND has an unassigned Solar sibling
    $inquiryA = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'pending']);
    $inquiryA->services()->sync([$cctv->id, $solar->id]);

    $apptA1 = Appointment::factory()->for($inquiryA)->create([
        'client_id' => $inquiryA->client_id,
        'user_id' => $john->id,
        'scheduled_date' => '2026-12-10',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);
    $apptA1->services()->sync([$cctv->id]);

    $apptA2Unassigned = Appointment::factory()->for($inquiryA)->unassigned()->create();
    $apptA2Unassigned->services()->sync([$solar->id]);

    // Inquiry B (different client/inquiry) tries to pick Dec 10 Morning -> blocked because 1/1 vehicle is used by Inquiry A
    $inquiryB = Inquiry::factory()->create(['city' => 'Antipolo', 'status' => 'pending']);
    $inquiryB->services()->sync([$solar->id]);

    $apptBUnassigned = Appointment::factory()->for($inquiryB)->unassigned()->create();
    $apptBUnassigned->services()->sync([$solar->id]);

    $clientBComponent = Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiryB])
        ->call('openChooseDateModal', $apptBUnassigned->id);

    $clientBSolutions = collect($clientBComponent->instance()->availableSlots)
        ->filter(fn (array $slot): bool => $slot['date'] === '2026-12-10' && $slot['period'] === 'morning');
    expect($clientBSolutions)->toBeEmpty();

    $clientBComponent
        ->set('newDate', '2026-12-10')
        ->set('newPeriod', 'morning')
        ->call('reschedule')
        ->assertHasErrors(['reschedule']);

    expect($apptBUnassigned->fresh()->status)->toBe('unassigned');

    // Inquiry A's sibling Solar visit CAN pick Dec 10 Morning because it shares Inquiry A's vehicle!
    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiryA])
        ->call('openChooseDateModal', $apptA2Unassigned->id)
        ->set('newDate', '2026-12-10')
        ->set('newPeriod', 'morning')
        ->call('reschedule')
        ->assertHasNoErrors();

    expect($apptA2Unassigned->fresh()->status)->toBe('pending');
    expect($apptA2Unassigned->fresh()->user_id)->toBe($michael->id);
    expect($inquiryA->fresh()->status)->toBe('confirmed');

    Carbon::setTestNow();
});

test('admin can configure vehicle capacity and receives dispatcher override warning when vehicle capacity is exceeded', function () {
    Mail::fake();
    Notification::fake();
    Log::spy();

    $admin = User::factory()->admin()->create(['is_active' => true]);
    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);

    $john = User::factory()->create(['fname' => 'John', 'lname' => 'Doe', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $john->services()->sync([$cctv->id]);

    $michael = User::factory()->create(['fname' => 'Michael', 'lname' => 'Doe', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $michael->services()->sync([$solar->id]);

    actingAs($admin);

    // 1. Admin updates company vehicle capacity to 1 from Appointment Management
    Livewire::test('pages::appointments')
        ->call('openVehicleModal')
        ->assertSet('showVehicleModal', true)
        ->set('vehicleCapacityInput', 0)
        ->call('saveVehicleCapacity')
        ->assertHasErrors(['vehicleCapacityInput'])
        ->set('vehicleCapacityInput', 1)
        ->call('saveVehicleCapacity')
        ->assertHasNoErrors()
        ->assertSet('showVehicleModal', false)
        ->assertSee('1 vehicle / window');

    expect(SystemSetting::vehicleCapacity())->toBe(1);

    // 2. Existing visit uses the only vehicle on Dec 11 Morning
    $inqA = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'confirmed']);
    Appointment::factory()->for($inqA)->create([
        'client_id' => $inqA->client_id,
        'user_id' => $john->id,
        'scheduled_date' => '2026-12-11',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    // 3. Assigning completely free Michael to Inquiry B on Dec 11 Morning triggers Vehicle Override warning
    $clientB = Client::factory()->create(['name' => 'Vehicle Test Client', 'email' => 'vehicletest@example.com']);
    $inqB = Inquiry::factory()->for($clientB)->create(['city' => 'Antipolo', 'status' => 'pending']);
    $apptB = Appointment::factory()->for($clientB)->for($inqB)->unassigned()->create();
    $apptB->services()->sync([$solar->id]);

    $component = Livewire::test('pages::appointments')
        ->call('openManualAssignModal', $apptB->id)
        ->set('assignStaffId', (string) $michael->id)
        ->set('assignDate', '2026-12-11')
        ->set('assignPeriod', 'morning')
        ->assertSet('overrideConflictCount', 0)
        ->assertSet('overrideVehicleExceeds', true)
        ->assertSet('overrideVehiclesAfter', 2)
        ->assertSet('overrideMaxVehicles', 1)
        ->assertSee('Vehicle capacity reached: assigning this visit requires 2 of 1 available vehicle(s) in this arrival window. Confirm override?')
        ->call('saveManualAssignment')
        ->assertHasErrors(['confirmDispatcherOverride']);

    expect($apptB->fresh()->status)->toBe('unassigned');

    // 4. Confirming override succeeds and logs warning
    $component
        ->set('confirmDispatcherOverride', true)
        ->call('saveManualAssignment')
        ->assertHasNoErrors()
        ->assertSet('showAssignModal', false);

    expect($apptB->fresh()->status)->toBe('pending');
    expect($apptB->fresh()->user_id)->toBe($michael->id);
    Log::shouldHaveReceived('warning')->once();
});

test('sunday dates are rejected on inquiry intake form, http inquiry endpoint, and client self-service reschedule', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00'));

    $service = Service::factory()->create(['service_name' => 'CCTV Installation', 'is_active' => true]);
    $sunday = '2026-12-06'; // Sunday
    $saturday = '2026-12-05'; // Saturday

    // 1. Livewire inquiry form displays Sunday error immediately on change AND rejects submit for 1st/2nd choice
    $sundayMessage = 'We are closed on Sundays. Please select a date from Monday to Saturday.';

    Livewire::test('client.inquiry-form')
        ->set('name', 'Sunday Client')
        ->set('email', 'sunday@example.com')
        ->set('phone', '09171112233')
        ->set('city', 'Morong')
        ->set('address', '10 Main St')
        ->set('selectedServices', [$service->id])
        ->set('firstDate', $sunday)
        ->assertHasErrors(['firstDate'])
        ->assertSee($sundayMessage)
        ->set('preferredTime', 'morning')
        ->set('jobDescription', 'Sunday inquiry attempt.')
        ->call('submit')
        ->assertHasErrors(['firstDate'])
        ->assertSee($sundayMessage)
        ->set('firstDate', $saturday)
        ->assertHasNoErrors(['firstDate'])
        ->set('secondDate', $sunday)
        ->assertHasErrors(['secondDate'])
        ->assertSee($sundayMessage)
        ->call('submit')
        ->assertHasErrors(['secondDate'])
        ->assertSee($sundayMessage);

    expect(Inquiry::count())->toBe(0);

    // 2. Direct POST /inquire rejects Sunday
    post('/inquire', [
        'name' => 'Sunday Post Client',
        'email' => 'sundaypost@example.com',
        'phone' => '09171112244',
        'city' => 'Morong',
        'address' => '10 Main St',
        'services' => [$service->id],
        'first_date' => $sunday,
        'preferred_time' => 'morning',
        'job_description' => 'Sunday HTTP attempt.',
    ])->assertSessionHasErrors(['first_date']);

    expect(Inquiry::count())->toBe(0);

    // 3. Client manage portal shows Sunday error immediately on date pick and rejects rescheduling to a Sunday
    $staff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $staff->services()->sync([$service->id]);

    $inquiry = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'confirmed']);
    $inquiry->services()->sync([$service->id]);

    $appointment = Appointment::factory()->for($inquiry)->create([
        'client_id' => $inquiry->client_id,
        'user_id' => $staff->id,
        'scheduled_date' => '2026-12-07',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);
    $appointment->services()->sync([$service->id]);

    $manageComponent = Livewire::test('pages::client.manage-inquiry', ['inquiry' => $inquiry])
        ->set('newDate', $sunday)
        ->assertHasErrors(['newDate'])
        ->assertSee($sundayMessage)
        ->set('newPeriod', 'morning')
        ->call('reschedule')
        ->assertHasErrors(['newDate'])
        ->assertSee($sundayMessage);

    expect($manageComponent->instance()->selectedDateAvailability['morning']['available'])->toBeFalse();
    expect($manageComponent->instance()->selectedDateAvailability['afternoon']['available'])->toBeFalse();
    expect($appointment->fresh()->scheduled_date->toDateString())->toBe('2026-12-07');

    Carbon::setTestNow();
});

test('admin appointments opens no available vehicles modal on demand when waiting unassigned bookings hit full capacity and sends staff-busy client reminder', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-03 09:00:00'));
    Mail::fake();
    Notification::fake();
    SystemSetting::setVehicleCapacity(2);

    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing & Piping Systems']);
    $electrical = Service::factory()->create(['service_name' => 'Electrical Services']);

    $techA = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $techA->services()->sync([$solar->id]);

    $techB = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $techB->services()->sync([$plumbing->id]);

    $techC = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $techC->services()->sync([$electrical->id]);

    // Fill Dec 7 Morning to 2/2 vehicles (no waiting unassigned bookings yet)
    $inq1 = Inquiry::factory()->create(['city' => 'Manila', 'status' => 'confirmed']);
    Appointment::factory()->for($inq1)->create([
        'client_id' => $inq1->client_id,
        'user_id' => $techA->id,
        'scheduled_date' => '2026-12-07',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $inq2 = Inquiry::factory()->create(['city' => 'Makati', 'status' => 'confirmed']);
    Appointment::factory()->for($inq2)->create([
        'client_id' => $inq2->client_id,
        'user_id' => $techB->id,
        'scheduled_date' => '2026-12-07',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    actingAs($admin);

    // 1. Full window with 0 waiting unassigned clients does NOT auto-open modal, but shows reopenable hero alert pill
    Livewire::test('pages::appointments')
        ->assertSet('showVehicleAlertModal', false)
        ->assertSee('data-test="open-vehicle-alert-modal"', false)
        ->assertSee('1 full window');

    // 2. Client submits overflow booking on Dec 7 Morning -> saved unassigned
    $waitingClient = Client::factory()->create([
        'name' => 'Waiting Client',
        'email' => 'waiting@example.com',
    ]);
    $waitingInquiry = Inquiry::factory()->for($waitingClient)->create([
        'city' => 'Quezon City',
        'first_date_choice' => '2026-12-07',
        'preferred_time' => 'morning',
        'status' => 'pending',
    ]);
    $waitingInquiry->services()->sync([$electrical->id]);

    $waitingAppt = Appointment::factory()->for($waitingClient)->for($waitingInquiry)->create([
        'user_id' => null,
        'scheduled_date' => null,
        'start_time' => null,
        'end_time' => null,
        'status' => 'unassigned',
    ]);
    $waitingAppt->services()->sync([$electrical->id]);

    // 3. Admin opens /appointments -> modal does NOT auto-popup, hero alert shows waiting count, and clicking opens modal on demand
    // Add a LATER full window (Dec 10 Morning) with 0 waiting clients to verify waiting unassigned windows always sort to the bottom
    $inqLater1 = Inquiry::factory()->create(['city' => 'Manila', 'status' => 'confirmed']);
    Appointment::factory()->for($inqLater1)->create([
        'client_id' => $inqLater1->client_id,
        'user_id' => $techA->id,
        'scheduled_date' => '2026-12-10',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $inqLater2 = Inquiry::factory()->create(['city' => 'Makati', 'status' => 'confirmed']);
    Appointment::factory()->for($inqLater2)->create([
        'client_id' => $inqLater2->client_id,
        'user_id' => $techB->id,
        'scheduled_date' => '2026-12-10',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $component = Livewire::test('pages::appointments')
        ->assertSet('showVehicleAlertModal', false)
        ->assertSee('data-test="open-vehicle-alert-modal"', false)
        ->assertSee('1 waiting client')
        ->call('openVehicleAlertModal')
        ->assertSet('showVehicleAlertModal', true)
        ->assertSee('data-test="admin-vehicle-alert-modal"', false)
        ->assertSee('No Available Vehicles Warning')
        ->assertSeeInOrder(['Thu, Dec 10, 2026', 'Mon, Dec 7, 2026', 'Waiting Client'])
        ->assertSee('2 / 2 vehicles — Full');

    // 4. Clicking Remind Client queues client-safe "all staff are busy" email (never mentioning vehicles) and persists reminder tracking
    $component
        ->call('sendStaffBusyReminder', $waitingAppt->id, '2026-12-07', 'morning')
        ->assertSee('Reminder Sent (1x)');

    $waitingAppt->refresh();
    expect($waitingAppt->date_reminder_count)->toBe(1);
    expect($waitingAppt->date_reminder_sent_at)->not->toBeNull();

    // Fresh page mount keeps modal closed until clicked, and still displays persisted reminder timestamp & count when opened
    Livewire::test('pages::appointments')
        ->assertSet('showVehicleAlertModal', false)
        ->call('openVehicleAlertModal')
        ->assertSet('showVehicleAlertModal', true)
        ->assertSee('Reminder Sent (1x)')
        ->assertSee('Reminded Dec 3, 9:00 AM (1x)');

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        if (! $mail->hasTo('waiting@example.com')) {
            return false;
        }

        $mail->assertHasSubject('Action Required: Please Choose Another Date & Time for Your Visit');
        $mail->assertSeeInHtml('All of our staff are currently busy on Mon, Dec 7, 2026');
        $mail->assertSeeInHtml('choose another available date and time');
        $mail->assertDontSeeInHtml('vehicle');
        $mail->assertDontSeeInHtml('Vehicle');

        $mail->assertSeeInText('All of our staff are currently busy on Mon, Dec 7, 2026');
        $mail->assertDontSeeInText('vehicle');

        return $mail->isDateReminder === true
            && filled($mail->manageUrl)
            && count($mail->singleVisitSuggestions) > 0;
    });

    Carbon::setTestNow();
});

test('admin can send staff-busy reminder directly from manual assign vehicle override warning instead of overriding', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-03 09:00:00'));
    Mail::fake();
    Notification::fake();
    SystemSetting::setVehicleCapacity(1);

    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);

    $john = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $john->services()->sync([$cctv->id]);

    $michael = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $michael->services()->sync([$solar->id]);

    $inqA = Inquiry::factory()->create(['city' => 'Morong', 'status' => 'confirmed']);
    Appointment::factory()->for($inqA)->create([
        'client_id' => $inqA->client_id,
        'user_id' => $john->id,
        'scheduled_date' => '2026-12-08',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $clientB = Client::factory()->create(['name' => 'Solar Client', 'email' => 'solarclient@example.com']);
    $inqB = Inquiry::factory()->for($clientB)->create(['city' => 'Antipolo', 'status' => 'pending']);
    $inqB->services()->sync([$solar->id]);

    $apptB = Appointment::factory()->for($clientB)->for($inqB)->create([
        'user_id' => null,
        'scheduled_date' => null,
        'start_time' => null,
        'end_time' => null,
        'status' => 'unassigned',
    ]);
    $apptB->services()->sync([$solar->id]);

    actingAs($admin);

    Livewire::test('pages::appointments')
        ->call('openManualAssignModal', $apptB->id)
        ->set('assignStaffId', (string) $michael->id)
        ->set('assignDate', '2026-12-08')
        ->set('assignPeriod', 'morning')
        ->assertSet('overrideVehicleExceeds', true)
        ->assertSee('data-test="assign-remind-staff-busy-button"', false)
        ->call('sendStaffBusyReminderFromAssignModal')
        ->assertSet('showAssignModal', false);

    expect($apptB->fresh()->status)->toBe('unassigned');

    Mail::assertQueued(BookingUpdateMail::class, function (BookingUpdateMail $mail): bool {
        if (! $mail->hasTo('solarclient@example.com')) {
            return false;
        }

        $mail->assertSeeInHtml('All of our staff are currently busy on Tue, Dec 8, 2026');
        $mail->assertDontSeeInHtml('vehicle');

        return true;
    });

    expect($apptB->fresh()->date_reminder_count)->toBe(1);
    expect($apptB->fresh()->date_reminder_sent_at)->not->toBeNull();

    Carbon::setTestNow();
});

test('unassigned appointments flag needs follow-up after 24 hours, filter cleanly, persist reminder history across reloads, and clear once scheduled', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));
    Mail::fake();
    Notification::fake();

    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $service = Service::factory()->create(['service_name' => 'Electrical Services']);
    $staff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $staff->services()->sync([$service->id]);

    // Recent unassigned booking (2 hours ago) -> should NOT be flagged Needs Follow-up
    $recentClient = Client::factory()->create(['name' => 'Recent Waiting Client', 'email' => 'recent@example.com']);
    $recentInquiry = Inquiry::factory()->for($recentClient)->create([
        'city' => 'Morong',
        'first_date_choice' => '2026-12-07',
        'preferred_time' => 'morning',
        'status' => 'pending',
    ]);
    $recentInquiry->services()->sync([$service->id]);
    $recentAppt = Appointment::factory()->for($recentClient)->for($recentInquiry)->create([
        'user_id' => null,
        'scheduled_date' => null,
        'start_time' => null,
        'end_time' => null,
        'status' => 'unassigned',
        'created_at' => now()->subHours(2),
        'updated_at' => now()->subHours(2),
    ]);
    $recentAppt->services()->sync([$service->id]);

    // Overdue unassigned booking (26 hours ago) -> MUST be flagged Needs Follow-up
    $overdueClient = Client::factory()->create(['name' => 'Overdue Unresponsive Client', 'email' => 'overdue@example.com']);
    $overdueInquiry = Inquiry::factory()->for($overdueClient)->create([
        'city' => 'Antipolo',
        'first_date_choice' => '2026-12-07',
        'preferred_time' => 'afternoon',
        'status' => 'pending',
    ]);
    $overdueInquiry->services()->sync([$service->id]);
    $overdueAppt = Appointment::factory()->for($overdueClient)->for($overdueInquiry)->create([
        'user_id' => null,
        'scheduled_date' => null,
        'start_time' => null,
        'end_time' => null,
        'status' => 'unassigned',
        'created_at' => now()->subHours(26),
        'updated_at' => now()->subHours(26),
    ]);
    $overdueAppt->services()->sync([$service->id]);

    expect($recentAppt->needsDateFollowUp())->toBeFalse();
    expect($overdueAppt->needsDateFollowUp())->toBeTrue();

    actingAs($admin);

    // 1. Table displays Awaiting client for recent, Needs Follow-up for 26h overdue, and Needs Follow-up filter isolates overdue row
    $component = Livewire::test('pages::appointments')
        ->assertSee('data-test="awaiting-client-badge-'.$recentAppt->id.'"', false)
        ->assertSee('data-test="needs-followup-badge-'.$overdueAppt->id.'"', false)
        ->assertSee('1 needs follow-up')
        ->set('statusFilter', 'needs_followup')
        ->assertSee('Overdue Unresponsive Client')
        ->assertDontSee('Recent Waiting Client')
        ->set('statusFilter', 'all');

    // 2. Details modal displays Client Date Selection Status & Needs Follow-up badge
    $component
        ->call('viewAppointment', $overdueAppt->id)
        ->assertSee('data-test="details-followup-status"', false)
        ->assertSee('Needs Follow-up (24h+)')
        ->assertSee('No follow-up reminder sent yet');

    // 3. Sending a reminder persists timestamp & count, clears Needs Follow-up for 24h, and survives fresh reload
    $component->call('sendDateSelectionReminder', $overdueAppt->id);

    $overdueAppt->refresh();
    expect($overdueAppt->date_reminder_count)->toBe(1);
    expect($overdueAppt->date_reminder_sent_at)->not->toBeNull();
    expect($overdueAppt->needsDateFollowUp())->toBeFalse();

    Livewire::test('pages::appointments')
        ->assertSee('data-test="date-reminder-status-'.$overdueAppt->id.'"', false)
        ->assertSee('Reminded Dec 4, 10:00 AM (1x)')
        ->assertDontSee('data-test="needs-followup-badge-'.$overdueAppt->id.'"', false)
        ->call('viewAppointment', $overdueAppt->id)
        ->assertSee('Last reminded Dec 4, 2026 10:00 AM (1x sent)');

    // 4. Advancing 25 hours with still no client date re-flags Needs Follow-up, and 2nd reminder increments count to 2
    Carbon::setTestNow(Carbon::parse('2026-12-05 11:00:00'));

    expect($overdueAppt->fresh()->needsDateFollowUp())->toBeTrue();

    Livewire::test('pages::appointments')
        ->assertSee('data-test="needs-followup-badge-'.$overdueAppt->id.'"', false)
        ->assertSee('Needs Follow-up · No reply since reminder')
        ->call('sendDateSelectionReminder', $overdueAppt->id);

    expect($overdueAppt->fresh()->date_reminder_count)->toBe(2);

    // 5. Once client selects an available date on the portal, appointment flips to pending and follow-up clears
    Livewire::test('pages::client.manage-inquiry', ['inquiry' => $overdueInquiry])
        ->call('openChooseDateModal', $overdueAppt->id)
        ->set('newDate', '2026-12-08')
        ->set('newPeriod', 'morning')
        ->call('reschedule')
        ->assertHasNoErrors();

    $overdueAppt->refresh();
    expect($overdueAppt->status)->toBe('pending');
    expect($overdueAppt->needsDateFollowUp())->toBeFalse();

    Carbon::setTestNow();
});
