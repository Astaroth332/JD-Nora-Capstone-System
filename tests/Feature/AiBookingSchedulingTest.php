<?php

use App\Ai\Agents\BookingAssistant;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\User;
use App\Services\AppointmentAvailabilityService;
use App\Services\BookingCommitService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Prompts\AgentPrompt;

test('multi-skilled staff bundles multiple services into one AI appointment without sending client PII', function () {
    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $electrical = Service::factory()->create(['service_name' => 'Electrical Services']);

    $multiSkilledStaff = User::factory()->create([
        'role' => 'staff',
        'status' => 'available',
        'is_active' => true,
    ]);
    $multiSkilledStaff->services()->sync([$solar->id, $electrical->id]);

    $client = Client::factory()->create([
        'name' => 'Secret Client Name',
        'email' => 'secret-client@example.com',
        'phone' => '09998887777',
        'address' => '999 Private Street, Barangay San Pedro',
    ]);

    $firstDate = '2026-12-07';
    $secondDate = '2026-12-08';

    $inquiry = Inquiry::factory()->for($client)->create([
        'city' => 'Morong',
        'first_date_choice' => $firstDate,
        'second_date_choice' => $secondDate,
        'preferred_time' => 'morning',
    ]);
    $inquiry->services()->sync([$solar->id, $electrical->id]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$solar->id, $electrical->id],
                    'status' => 'pending',
                    'staff_id' => $multiSkilledStaff->id,
                    'scheduled_date' => $firstDate,
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Staff member holds both Solar Installation and Electrical Services; bundled into one visit.',
            'email_summary' => 'Your solar and electrical inspection is scheduled in a single morning visit.',
        ],
    ]);

    $result = app(BookingCommitService::class)->bookInquiry(
        inquiry: $inquiry,
        serviceIds: [$solar->id, $electrical->id],
        city: 'Morong',
        preferredSlots: [
            ['choice' => 1, 'date' => $firstDate, 'period' => 'morning'],
            ['choice' => 2, 'date' => $secondDate, 'period' => 'morning'],
        ],
        bookingNotes: 'Gate code 1234',
    );

    expect($result['booking_source'])->toBe('ai');
    expect($result['appointments'])->toHaveCount(1);

    $appointment = $result['appointments']->first();
    expect($appointment->user_id)->toBe($multiSkilledStaff->id);
    expect($appointment->status)->toBe('pending');
    expect($inquiry->fresh()->status)->toBe('confirmed');
    expect($appointment->booking_source)->toBe('ai');
    expect($appointment->scheduled_date->toDateString())->toBe($firstDate);
    expect($appointment->start_time)->toBe('08:00:00');
    expect($appointment->end_time)->toBe('12:00:00');
    expect($appointment->services->pluck('id')->sort()->values()->all())
        ->toBe(collect([$solar->id, $electrical->id])->sort()->values()->all());

    BookingAssistant::assertPrompted(function (AgentPrompt $prompt): bool {
        return $prompt->contains('Morong')
            && $prompt->contains('Gate code 1234')
            && ! $prompt->contains('Secret Client Name')
            && ! $prompt->contains('secret-client@example.com')
            && ! $prompt->contains('09998887777')
            && ! $prompt->contains('999 Private Street');
    });
});

test('incompatible specialties split into minimal separate appointments', function () {
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing & Piping Systems']);
    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);

    $plumber = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $plumber->services()->sync([$plumbing->id]);

    $cctvTech = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $cctvTech->services()->sync([$cctv->id]);

    $firstDate = '2026-12-07';
    $secondDate = '2026-12-08';

    $inquiry = Inquiry::factory()->create([
        'city' => 'Baras',
        'first_date_choice' => $firstDate,
        'second_date_choice' => $secondDate,
    ]);
    $inquiry->services()->sync([$plumbing->id, $cctv->id]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$plumbing->id],
                    'status' => 'pending',
                    'staff_id' => $plumber->id,
                    'scheduled_date' => $firstDate,
                    'period' => 'morning',
                ],
                [
                    'service_ids' => [$cctv->id],
                    'status' => 'pending',
                    'staff_id' => $cctvTech->id,
                    'scheduled_date' => $firstDate,
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Split into 2 specialist visits because no single staff holds both Plumbing and CCTV.',
            'email_summary' => 'Two specialized technicians have been scheduled for your plumbing and CCTV requests.',
        ],
    ]);

    $result = app(BookingCommitService::class)->bookInquiry(
        inquiry: $inquiry,
        serviceIds: [$plumbing->id, $cctv->id],
        city: 'Baras',
        preferredSlots: [
            ['choice' => 1, 'date' => $firstDate, 'period' => 'morning'],
            ['choice' => 2, 'date' => $secondDate, 'period' => 'morning'],
        ],
    );

    expect($result['booking_source'])->toBe('ai');
    expect($result['appointments'])->toHaveCount(2);

    $plumbingAppt = $result['appointments']->firstWhere('user_id', $plumber->id);
    $cctvAppt = $result['appointments']->firstWhere('user_id', $cctvTech->id);

    expect($plumbingAppt?->services->pluck('id')->all())->toBe([$plumbing->id]);
    expect($cctvAppt?->services->pluck('id')->all())->toBe([$cctv->id]);
});

test('same-city inquiry pairs into a second visit in the same arrival window while cross-city and third visits are blocked', function () {
    $electrical = Service::factory()->create(['service_name' => 'Electrical Services']);
    $staff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $staff->services()->sync([$electrical->id]);

    $targetDate = '2026-12-09';
    $secondDate = '2026-12-10';

    // Existing 1st morning visit in Morong
    $existingInquiry = Inquiry::factory()->create(['city' => 'Morong']);
    Appointment::factory()->for($existingInquiry)->create([
        'client_id' => $existingInquiry->client_id,
        'user_id' => $staff->id,
        'scheduled_date' => $targetDate,
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    $availabilityService = app(AppointmentAvailabilityService::class);

    // Different city ('Antipolo') must be blocked from morning slot
    $crossCityAvailability = $availabilityService->getVerifiedAvailability(
        [$electrical->id],
        'Antipolo',
        [['choice' => 1, 'date' => $targetDate, 'period' => 'morning']],
    );
    expect($crossCityAvailability['staff'][0]['open_slots'])->toBeEmpty();

    // Same city with mixed casing/whitespace ('  morong  ') sees same_city_pair
    $sameCityAvailability = $availabilityService->getVerifiedAvailability(
        [$electrical->id],
        '  morong  ',
        [['choice' => 1, 'date' => $targetDate, 'period' => 'morning']],
    );
    expect($sameCityAvailability['staff'][0]['open_slots'])->toHaveCount(1);
    expect($sameCityAvailability['staff'][0]['open_slots'][0]['slot_type'])->toBe('same_city_pair');
    expect($sameCityAvailability['staff'][0]['open_slots'][0]['existing_visit_count'])->toBe(1);

    // Book the 2nd same-city visit via fallback matcher -> pairs into morning on $targetDate
    BookingAssistant::fake([fn () => throw new RuntimeException('Simulate fallback for pairing test')]);

    $pairedInquiry = Inquiry::factory()->create(['city' => '  morong  ']);
    $pairedResult = app(BookingCommitService::class)->bookInquiry(
        inquiry: $pairedInquiry,
        serviceIds: [$electrical->id],
        city: '  morong  ',
        preferredSlots: [
            ['choice' => 1, 'date' => $targetDate, 'period' => 'morning'],
            ['choice' => 2, 'date' => $secondDate, 'period' => 'morning'],
        ],
    );

    expect($pairedResult['appointments'])->toHaveCount(1);
    expect($pairedResult['appointments']->first()->scheduled_date->toDateString())->toBe($targetDate);
    expect($pairedResult['appointments']->first()->user_id)->toBe($staff->id);

    // A 3rd Morong inquiry in that same morning window must be blocked from $targetDate morning and move to $secondDate
    BookingAssistant::fake([fn () => throw new RuntimeException('Simulate fallback for 3rd visit test')]);

    $thirdInquiry = Inquiry::factory()->create(['city' => 'Morong']);
    $thirdResult = app(BookingCommitService::class)->bookInquiry(
        inquiry: $thirdInquiry,
        serviceIds: [$electrical->id],
        city: 'Morong',
        preferredSlots: [
            ['choice' => 1, 'date' => $targetDate, 'period' => 'morning'],
            ['choice' => 2, 'date' => $secondDate, 'period' => 'morning'],
        ],
    );

    expect($thirdResult['appointments']->first()->scheduled_date->toDateString())->toBe($secondDate);
    expect($thirdResult['appointments']->first()->user_id)->toBe($staff->id);
});

test('same-city morning visit consolidates onto already-dispatched same-city staff instead of consuming a second free staff', function () {
    $electrical = Service::factory()->create(['service_name' => 'Electrical Services']);
    $cctv = Service::factory()->create(['service_name' => 'CCTV Installation']);

    $pairedStaff = User::factory()->create(['fname' => 'John', 'lname' => 'Doe', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $pairedStaff->services()->sync([$electrical->id, $cctv->id]);

    $freeStaff = User::factory()->create(['fname' => 'Mark', 'lname' => 'Doe', 'role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $freeStaff->services()->sync([$electrical->id]);

    $targetDate = '2026-12-03';

    // Existing morning appointment in Morong with 2 bundled services assigned to $pairedStaff
    $firstInquiry = Inquiry::factory()->create(['city' => 'Morong']);
    $firstAppointment = Appointment::factory()->for($firstInquiry)->create([
        'client_id' => $firstInquiry->client_id,
        'user_id' => $pairedStaff->id,
        'scheduled_date' => $targetDate,
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);
    $firstAppointment->services()->sync([$electrical->id, $cctv->id]);

    // Case 1: AI picks $pairedStaff via same_city_pair -> accepted as booking_source = ai
    $secondInquiry = Inquiry::factory()->create(['city' => 'Morong']);
    $secondInquiry->services()->sync([$electrical->id]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$electrical->id],
                    'status' => 'pending',
                    'staff_id' => $pairedStaff->id,
                    'scheduled_date' => $targetDate,
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Consolidated second Morong morning visit onto same_city_pair staff.',
            'email_summary' => 'Your Electrical Services visit is scheduled for Morong on Dec 3 morning.',
        ],
    ]);

    $aiResult = app(BookingCommitService::class)->bookInquiry(
        inquiry: $secondInquiry,
        serviceIds: [$electrical->id],
        city: 'Morong',
        preferredSlots: [
            ['choice' => 1, 'date' => $targetDate, 'period' => 'morning'],
        ],
    );

    expect($aiResult['booking_source'])->toBe('ai');
    expect($aiResult['appointments']->first()->user_id)->toBe($pairedStaff->id);

    // Case 2: If AI tries to choose $freeStaff while $pairedStaff has an open same_city_pair slot, BookingCommitService enforces consolidation via fallback
    $aiResult['appointments']->first()->delete();

    $thirdInquiry = Inquiry::factory()->create(['city' => 'Morong']);
    $thirdInquiry->services()->sync([$electrical->id]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$electrical->id],
                    'status' => 'pending',
                    'staff_id' => $freeStaff->id,
                    'scheduled_date' => $targetDate,
                    'period' => 'morning',
                ],
            ],
            'ai_reasoning' => 'Chose free staff instead of pairing.',
            'email_summary' => 'Scheduled with free staff.',
        ],
    ]);

    $enforcedResult = app(BookingCommitService::class)->bookInquiry(
        inquiry: $thirdInquiry,
        serviceIds: [$electrical->id],
        city: 'Morong',
        preferredSlots: [
            ['choice' => 1, 'date' => $targetDate, 'period' => 'morning'],
        ],
    );

    expect($enforcedResult['booking_source'])->toBe('fallback');
    expect($enforcedResult['appointments']->first()->user_id)->toBe($pairedStaff->id);
});

test('full specialty across both choices saves cleanly as unassigned and extends Inquiry manageUrl expiry', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));

    $solar = Service::factory()->create(['service_name' => 'Solar Installation']);
    $electrical = Service::factory()->create(['service_name' => 'Electrical Services']);

    $solarStaff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $solarStaff->services()->sync([$solar->id]);

    $electricalStaff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $electricalStaff->services()->sync([$electrical->id]);

    $choice1 = '2026-12-03';
    $choice2 = '2026-12-04';

    // Fill solarStaff on both choice1 and choice2 with a different city so they cannot pair
    foreach ([$choice1, $choice2] as $date) {
        $busyInquiry = Inquiry::factory()->create(['city' => 'Antipolo']);
        Appointment::factory()->for($busyInquiry)->create([
            'client_id' => $busyInquiry->client_id,
            'user_id' => $solarStaff->id,
            'scheduled_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'status' => 'ongoing',
        ]);
    }

    $inquiry = Inquiry::factory()->create([
        'city' => 'Morong',
        'first_date_choice' => $choice1,
        'second_date_choice' => $choice2,
    ]);
    $inquiry->services()->sync([$solar->id, $electrical->id]);

    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$electrical->id],
                    'status' => 'pending',
                    'staff_id' => $electricalStaff->id,
                    'scheduled_date' => $choice1,
                    'period' => 'morning',
                ],
                [
                    'service_ids' => [$solar->id],
                    'status' => 'unassigned',
                    'staff_id' => null,
                    'scheduled_date' => null,
                    'period' => null,
                ],
            ],
            'ai_reasoning' => 'Electrical scheduled on 1st choice; Solar specialist is full on both dates so saved unassigned.',
            'email_summary' => 'Electrical is scheduled; please pick an open date for Solar Installation.',
        ],
    ]);

    $result = app(BookingCommitService::class)->bookInquiry(
        inquiry: $inquiry,
        serviceIds: [$solar->id, $electrical->id],
        city: 'Morong',
        preferredSlots: [
            ['choice' => 1, 'date' => $choice1, 'period' => 'morning'],
            ['choice' => 2, 'date' => $choice2, 'period' => 'morning'],
        ],
    );

    expect($result['appointments'])->toHaveCount(2);

    $unassigned = $result['appointments']->firstWhere('status', 'unassigned');
    $scheduled = $result['appointments']->firstWhere('status', 'pending');

    expect($unassigned)->not->toBeNull();
    expect($inquiry->fresh()->status)->toBe('pending');
    expect($unassigned->user_id)->toBeNull();
    expect($unassigned->scheduled_date)->toBeNull();
    expect($unassigned->start_time)->toBeNull();
    expect($unassigned->end_time)->toBeNull();
    expect($unassigned->services->pluck('id')->all())->toBe([$solar->id]);
    expect($unassigned->canModify())->toBeTrue();

    expect($scheduled)->not->toBeNull();
    expect($scheduled->services->pluck('id')->all())->toBe([$electrical->id]);

    // Signed URL expiry: max(latest_scheduled_at + 24h = 2026-12-04 08:00, now + 14d = 2026-12-15 09:00)
    $manageUrlWithUnassigned = $inquiry->fresh()->manageUrl();
    parse_str((string) parse_url($manageUrlWithUnassigned, PHP_URL_QUERY), $queryWithUnassigned);
    expect((int) $queryWithUnassigned['expires'])->toBe(now()->addDays(14)->timestamp);

    // If unassigned appointment is resolved/cancelled and only scheduled remains, expiry reverts to latest_scheduled_at + 24h
    $unassigned->update(['status' => 'cancelled']);
    $manageUrlScheduledOnly = $inquiry->fresh()->manageUrl();
    parse_str((string) parse_url($manageUrlScheduledOnly, PHP_URL_QUERY), $queryScheduledOnly);
    expect((int) $queryScheduledOnly['expires'])->toBe($scheduled->scheduledAt()->addHours(24)->timestamp);

    Carbon::setTestNow();
});

test('AI timeout exception and hallucinated staff ID fall back seamlessly to FallbackBookingMatcher', function () {
    $plumbing = Service::factory()->create(['service_name' => 'Plumbing & Piping Systems']);
    $qualifiedStaff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $qualifiedStaff->services()->sync([$plumbing->id]);

    $unqualifiedStaff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);

    $firstDate = '2026-12-11';
    $secondDate = '2026-12-12';

    // 1. Timeout / exception thrown by AI SDK
    BookingAssistant::fake([
        fn () => throw new RuntimeException('Gemini 429 rate limit exceeded'),
    ]);

    $inquiryOne = Inquiry::factory()->create(['city' => 'Tanay']);
    $resultOne = app(BookingCommitService::class)->bookInquiry(
        inquiry: $inquiryOne,
        serviceIds: [$plumbing->id],
        city: 'Tanay',
        preferredSlots: [
            ['choice' => 1, 'date' => $firstDate, 'period' => 'morning'],
            ['choice' => 2, 'date' => $secondDate, 'period' => 'morning'],
        ],
    );

    expect($resultOne['booking_source'])->toBe('fallback');
    expect($resultOne['appointments'])->toHaveCount(1);
    expect($resultOne['appointments']->first()->booking_source)->toBe('fallback');
    expect($resultOne['appointments']->first()->user_id)->toBe($qualifiedStaff->id);
    expect($resultOne['appointments']->first()->scheduled_date->toDateString())->toBe($firstDate);

    // 2. Hallucinated / unqualified staff ID returned by AI SDK
    BookingAssistant::fake([
        [
            'appointments' => [
                [
                    'service_ids' => [$plumbing->id],
                    'status' => 'pending',
                    'staff_id' => $unqualifiedStaff->id,
                    'scheduled_date' => $firstDate,
                    'period' => 'afternoon',
                ],
            ],
            'ai_reasoning' => 'Picked wrong unqualified staff.',
            'email_summary' => 'Should be rejected by validator.',
        ],
    ]);

    $inquiryTwo = Inquiry::factory()->create(['city' => 'Teresa']);
    $resultTwo = app(BookingCommitService::class)->bookInquiry(
        inquiry: $inquiryTwo,
        serviceIds: [$plumbing->id],
        city: 'Teresa',
        preferredSlots: [
            ['choice' => 1, 'date' => $firstDate, 'period' => 'afternoon'],
            ['choice' => 2, 'date' => $secondDate, 'period' => 'afternoon'],
        ],
    );

    expect($resultTwo['booking_source'])->toBe('fallback');
    expect($resultTwo['appointments']->first()->user_id)->toBe($qualifiedStaff->id);
    expect($resultTwo['appointments']->first()->services->pluck('id')->all())->toBe([$plumbing->id]);
});

test('getSingleAppointmentSuggestions returns up to 5 valid dates in at most 2 SQL queries and respects multi-skill requirements', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00'));

    $serviceA = Service::factory()->create(['service_name' => 'Carpentry & Fit-Out Works']);
    $serviceB = Service::factory()->create(['service_name' => 'Metal Fabrications & Artistry']);

    $specialistA = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $specialistA->services()->sync([$serviceA->id]);

    $specialistB = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $specialistB->services()->sync([$serviceB->id]);

    $availabilityService = app(AppointmentAvailabilityService::class);

    // No single staff holds both services -> returns []
    expect($availabilityService->getSingleAppointmentSuggestions([$serviceA->id, $serviceB->id], 'Morong', 5, 14))->toBe([]);

    // Now create one multi-skilled staff holding both services
    $multiStaff = User::factory()->create(['role' => 'staff', 'status' => 'available', 'is_active' => true]);
    $multiStaff->services()->sync([$serviceA->id, $serviceB->id]);

    // Block tomorrow morning (2026-12-02 morning) with an Antipolo visit
    $busyInquiry = Inquiry::factory()->create(['city' => 'Antipolo']);
    Appointment::factory()->for($busyInquiry)->create([
        'client_id' => $busyInquiry->client_id,
        'user_id' => $multiStaff->id,
        'scheduled_date' => '2026-12-02',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'status' => 'pending',
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $suggestions = $availabilityService->getSingleAppointmentSuggestions([$serviceA->id, $serviceB->id], 'Morong', 5, 14);
    $queryCount = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($queryCount)->toBeLessThanOrEqual(2);
    expect($suggestions)->toHaveCount(5);
    // 2026-12-02 morning was blocked (cross-city Antipolo), so first suggestion must be 2026-12-02 afternoon
    expect($suggestions[0]['date'])->toBe('2026-12-02');
    expect($suggestions[0]['period'])->toBe('afternoon');

    // Verify getOpenSlotsForService also runs in <= 2 queries and excludes Sundays
    DB::flushQueryLog();
    DB::enableQueryLog();

    $openSlots = $availabilityService->getOpenSlotsForService($serviceA->id, 'Morong', 7);
    $serviceQueryCount = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($serviceQueryCount)->toBeLessThanOrEqual(2);
    expect($openSlots)->not->toBeEmpty();
    foreach ($openSlots as $slot) {
        expect(Carbon::parse($slot['date'])->isSunday())->toBeFalse();
    }

    Carbon::setTestNow();
});
