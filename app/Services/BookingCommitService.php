<?php

namespace App\Services;

use App\Ai\Agents\BookingAssistant;
use App\Models\Appointment;
use App\Models\Inquiry;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class BookingCommitService
{
    public function __construct(
        public AppointmentAvailabilityService $availabilityService,
        public FallbackBookingMatcher $fallbackMatcher,
    ) {}

    /**
     * Plan and atomically commit one or more appointments for an inquiry.
     *
     * @param  array<int, int|string>  $serviceIds
     * @param  array<int, array{date: string, period: string, choice?: int}>  $preferredSlots
     * @return array{
     *     appointments: Collection<int, Appointment>,
     *     booking_source: string,
     *     ai_reasoning: string,
     *     email_summary: string
     * }
     */
    public function bookInquiry(
        Inquiry $inquiry,
        array $serviceIds,
        string $city,
        array $preferredSlots,
        ?string $bookingNotes = null,
    ): array {
        $uniqueServiceIds = $this->availabilityService->normalizeServiceIds($serviceIds);
        $normalizedSlots = $this->availabilityService->normalizePreferredSlots($preferredSlots);
        $verifiedAvailability = $this->availabilityService->getVerifiedAvailability(
            $uniqueServiceIds,
            $city,
            $normalizedSlots,
            $inquiry->id,
        );

        /** @var array<int, string> $serviceNamesById */
        $serviceNamesById = Service::query()
            ->whereIn('id', $uniqueServiceIds)
            ->orderBy('id')
            ->pluck('service_name', 'id')
            ->all();

        $plan = $this->resolveInitialPlan(
            $uniqueServiceIds,
            $serviceNamesById,
            $city,
            $normalizedSlots,
            $verifiedAvailability,
            $bookingNotes,
            $inquiry->id,
        );

        return DB::transaction(function () use (
            $inquiry,
            $uniqueServiceIds,
            $city,
            $normalizedSlots,
            $plan,
        ): array {
            $lockedInquiry = Inquiry::query()
                ->whereKey($inquiry->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedAvailability = $this->buildLockedAvailability(
                $uniqueServiceIds,
                $city,
                $normalizedSlots,
                $lockedInquiry->id,
            );

            $validatedLockedPlan = $this->validatePlan(
                $plan,
                $uniqueServiceIds,
                $lockedAvailability['preferred_slots'],
                $lockedAvailability,
                $lockedInquiry->id,
            );

            if ($validatedLockedPlan === null) {
                $finalPlan = $this->fallbackMatcher->match(
                    $uniqueServiceIds,
                    $city,
                    $lockedAvailability['preferred_slots'],
                    $lockedAvailability,
                    $lockedInquiry->id,
                );
            } else {
                $finalPlan = [
                    'booking_source' => $plan['booking_source'],
                    'appointments' => $validatedLockedPlan['appointments'],
                    'ai_reasoning' => $validatedLockedPlan['ai_reasoning'],
                    'email_summary' => $validatedLockedPlan['email_summary'],
                ];
            }

            $createdAppointments = new Collection;

            foreach ($finalPlan['appointments'] as $item) {
                $isScheduled = $item['status'] === 'pending' && $item['staff_id'] !== null;
                $times = $isScheduled && isset(Appointment::SLOT_TIMES[$item['period']])
                    ? Appointment::SLOT_TIMES[$item['period']]
                    : null;

                $appointment = Appointment::create([
                    'client_id' => $lockedInquiry->client_id,
                    'inquiry_id' => $lockedInquiry->id,
                    'user_id' => $isScheduled ? $item['staff_id'] : null,
                    'scheduled_date' => $isScheduled ? $item['scheduled_date'] : null,
                    'start_time' => $times !== null ? $times['start'] : null,
                    'end_time' => $times !== null ? $times['end'] : null,
                    'status' => $isScheduled ? 'pending' : 'unassigned',
                    'booking_source' => $finalPlan['booking_source'],
                    'ai_reasoning' => $finalPlan['ai_reasoning'],
                ]);

                $appointment->services()->sync($item['service_ids']);
                $createdAppointments->push($appointment->load(['services', 'assignedStaff']));
            }

            $lockedInquiry->syncStatusFromAppointments();
            $inquiry->refresh();

            return [
                'appointments' => $createdAppointments,
                'booking_source' => $finalPlan['booking_source'],
                'ai_reasoning' => $finalPlan['ai_reasoning'],
                'email_summary' => $finalPlan['email_summary'],
            ];
        });
    }

    /**
     * Ask the silent Gemini BookingAssistant for a plan, falling back to FallbackBookingMatcher on any failure or invalid output.
     *
     * @param  list<int>  $serviceIds
     * @param  array<int, string>  $serviceNamesById
     * @param  list<array{choice: int, date: string, period: string}>  $preferredSlots
     * @param  array<string, mixed>  $verifiedAvailability
     * @return array{
     *     booking_source: string,
     *     appointments: list<array{
     *         service_ids: list<int>,
     *         status: string,
     *         staff_id: ?int,
     *         scheduled_date: ?string,
     *         period: ?string
     *     }>,
     *     ai_reasoning: string,
     *     email_summary: string
     * }
     */
    protected function resolveInitialPlan(
        array $serviceIds,
        array $serviceNamesById,
        string $city,
        array $preferredSlots,
        array $verifiedAvailability,
        ?string $bookingNotes,
        ?int $inquiryId = null,
    ): array {
        $prompt = BookingAssistant::buildAnonymizedPrompt(
            $serviceNamesById,
            $city,
            $preferredSlots,
            $verifiedAvailability,
            $bookingNotes,
        );

        try {
            $configuredModel = config('services.gemini.model');
            $modelOverride = is_string($configuredModel) && $configuredModel !== '' ? $configuredModel : null;

            $response = (new BookingAssistant)->prompt(
                prompt: $prompt,
                model: $modelOverride,
            );

            $structured = $response->toArray();
            $validated = $this->validatePlan(
                $structured,
                $serviceIds,
                $preferredSlots,
                $verifiedAvailability,
                $inquiryId,
            );

            if ($validated !== null) {
                return [
                    'booking_source' => 'ai',
                    'appointments' => $validated['appointments'],
                    'ai_reasoning' => $validated['ai_reasoning'],
                    'email_summary' => $validated['email_summary'],
                ];
            }

            Log::warning('BookingAssistant returned an invalid or out-of-bounds plan; using fallback matcher.');
        } catch (Throwable $e) {
            Log::warning('BookingAssistant unavailable; using fallback matcher.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
        }

        return $this->fallbackMatcher->match(
            $serviceIds,
            $city,
            $preferredSlots,
            $verifiedAvailability,
            $inquiryId,
        );
    }

    /**
     * Strictly validate an AI-generated (or re-checked) plan against requested services, staff skills, preferred slots, and window capacity.
     *
     * @param  array<string, mixed>  $plan
     * @param  list<int>  $expectedServiceIds
     * @param  list<array{choice: int, date: string, period: string}>  $preferredSlots
     * @param  array<string, mixed>  $verifiedAvailability
     * @return array{
     *     appointments: list<array{
     *         service_ids: list<int>,
     *         status: string,
     *         staff_id: ?int,
     *         scheduled_date: ?string,
     *         period: ?string
     *     }>,
     *     ai_reasoning: string,
     *     email_summary: string
     * }|null
     */
    protected function validatePlan(
        array $plan,
        array $expectedServiceIds,
        array $preferredSlots,
        array $verifiedAvailability,
        ?int $inquiryId = null,
    ): ?array {
        if (! isset($plan['appointments']) || ! is_array($plan['appointments']) || $plan['appointments'] === []) {
            return null;
        }

        $aiReasoning = trim((string) ($plan['ai_reasoning'] ?? ''));
        $emailSummary = trim((string) ($plan['email_summary'] ?? ''));

        if ($aiReasoning === '' || $emailSummary === '') {
            return null;
        }

        $staffSkills = [];
        $openSlotCounts = [];

        foreach ($verifiedAvailability['staff'] ?? [] as $staffEntry) {
            $staffId = (int) $staffEntry['staff_id'];
            $staffSkills[$staffId] = array_map('intval', $staffEntry['service_ids']);

            foreach ($staffEntry['open_slots'] as $openSlot) {
                $slotKey = "{$staffId}|{$openSlot['date']}|{$openSlot['period']}";
                $openSlotCounts[$slotKey] = [
                    'visit_count' => (int) $openSlot['existing_visit_count'],
                    'slot_type' => $openSlot['slot_type'],
                ];
            }
        }

        $allowedSlots = [];

        foreach ($preferredSlots as $slot) {
            $allowedSlots["{$slot['date']}|{$slot['period']}"] = true;
        }

        $normalizedCity = (string) ($verifiedAvailability['normalized_city'] ?? '');
        $maxVehicles = (int) ($verifiedAvailability['vehicle_capacity']['max_vehicles'] ?? SystemSetting::vehicleCapacity());
        /** @var array<string, array<string, list<array{staff_id: ?int, inquiry_id: ?int}>>> $simulatedWindowTrips */
        $simulatedWindowTrips = $verifiedAvailability['vehicle_capacity']['window_trips'] ?? [];
        $coveredServices = [];
        $unassignedServiceIds = [];
        $normalizedAppointments = [];

        foreach ($plan['appointments'] as $rawItem) {
            if (! is_array($rawItem) || ! isset($rawItem['service_ids']) || ! is_array($rawItem['service_ids'])) {
                return null;
            }

            $itemServiceIds = $this->availabilityService->normalizeServiceIds($rawItem['service_ids']);

            if ($itemServiceIds === [] || count($itemServiceIds) !== count($rawItem['service_ids'])) {
                return null;
            }

            foreach ($itemServiceIds as $serviceId) {
                if (! in_array($serviceId, $expectedServiceIds, true) || isset($coveredServices[$serviceId])) {
                    return null;
                }

                $coveredServices[$serviceId] = true;
            }

            $status = (string) ($rawItem['status'] ?? '');

            if (! in_array($status, ['pending', 'unassigned'], true)) {
                return null;
            }

            if ($status === 'unassigned') {
                foreach ($itemServiceIds as $serviceId) {
                    $unassignedServiceIds[] = $serviceId;
                }

                $normalizedAppointments[] = [
                    'service_ids' => $itemServiceIds,
                    'status' => 'unassigned',
                    'staff_id' => null,
                    'scheduled_date' => null,
                    'period' => null,
                ];

                continue;
            }

            $staffId = isset($rawItem['staff_id']) ? (int) $rawItem['staff_id'] : null;
            $scheduledDate = isset($rawItem['scheduled_date']) ? trim((string) $rawItem['scheduled_date']) : null;
            $period = isset($rawItem['period']) ? trim((string) $rawItem['period']) : null;

            if ($staffId === null || $scheduledDate === null || $period === null) {
                return null;
            }

            if (! isset($staffSkills[$staffId]) || ! isset($allowedSlots["{$scheduledDate}|{$period}"])) {
                return null;
            }

            // Staff must hold EVERY service bundled into this visit.
            if (array_diff($itemServiceIds, $staffSkills[$staffId]) !== []) {
                return null;
            }

            $slotKey = "{$staffId}|{$scheduledDate}|{$period}";

            if (! isset($openSlotCounts[$slotKey])) {
                return null;
            }

            $currentCount = $openSlotCounts[$slotKey]['visit_count'];
            $canBook = $currentCount === 0 || ($currentCount === 1 && $normalizedCity !== '');

            if (! $canBook) {
                return null;
            }

            // Enforce same-city route consolidation: do not pick a 'free' staff when another qualified staff already has an open 'same_city_pair' slot on this exact date & period.
            if ($openSlotCounts[$slotKey]['slot_type'] === 'free' && $normalizedCity !== '') {
                foreach ($staffSkills as $candidateStaffId => $candidateSkills) {
                    if ($candidateStaffId === $staffId || array_diff($itemServiceIds, $candidateSkills) !== []) {
                        continue;
                    }

                    $candidateSlotKey = "{$candidateStaffId}|{$scheduledDate}|{$period}";

                    if (
                        isset($openSlotCounts[$candidateSlotKey])
                        && $openSlotCounts[$candidateSlotKey]['slot_type'] === 'same_city_pair'
                        && $openSlotCounts[$candidateSlotKey]['visit_count'] === 1
                    ) {
                        return null;
                    }
                }
            }

            $windowTrips = $simulatedWindowTrips[$scheduledDate][$period] ?? [];

            if (! $this->availabilityService->canFitVehicleCapacity($windowTrips, $staffId, $inquiryId, $maxVehicles)) {
                return null;
            }

            $openSlotCounts[$slotKey]['visit_count'] = $currentCount + 1;
            $simulatedWindowTrips[$scheduledDate][$period][] = [
                'staff_id' => $staffId,
                'inquiry_id' => $inquiryId,
            ];

            $normalizedAppointments[] = [
                'service_ids' => $itemServiceIds,
                'status' => 'pending',
                'staff_id' => $staffId,
                'scheduled_date' => $scheduledDate,
                'period' => $period,
            ];
        }

        // Exact 1-to-1 coverage of every requested service is mandatory.
        if (count($coveredServices) !== count($expectedServiceIds)) {
            return null;
        }

        // Reject plans where the AI unnecessarily marked a service "unassigned" even though a verified open, vehicle-compatible slot (including same-city pairing or same-inquiry carpooling) still exists.
        foreach ($unassignedServiceIds as $unassignedServiceId) {
            foreach ($preferredSlots as $slot) {
                $slotDate = $slot['date'];
                $slotPeriod = $slot['period'];
                $windowTrips = $simulatedWindowTrips[$slotDate][$slotPeriod] ?? [];

                foreach ($staffSkills as $candidateStaffId => $candidateSkills) {
                    if (! in_array($unassignedServiceId, $candidateSkills, true)) {
                        continue;
                    }

                    $candidateSlotKey = "{$candidateStaffId}|{$slotDate}|{$slotPeriod}";

                    if (! isset($openSlotCounts[$candidateSlotKey])) {
                        continue;
                    }

                    $candidateCount = $openSlotCounts[$candidateSlotKey]['visit_count'];
                    $candidateCanBook = $candidateCount === 0 || ($candidateCount === 1 && $normalizedCity !== '');

                    if (! $candidateCanBook) {
                        continue;
                    }

                    if ($this->availabilityService->canFitVehicleCapacity($windowTrips, $candidateStaffId, $inquiryId, $maxVehicles)) {
                        return null;
                    }
                }
            }
        }

        return [
            'appointments' => $normalizedAppointments,
            'ai_reasoning' => $aiReasoning,
            'email_summary' => $emailSummary,
        ];
    }

    /**
     * Re-build verified availability inside the active DB transaction with pessimistic row locks.
     *
     * @param  list<int>  $serviceIds
     * @param  list<array{choice: int, date: string, period: string}>  $preferredSlots
     * @return array<string, mixed>
     */
    protected function buildLockedAvailability(
        array $serviceIds,
        string $city,
        array $preferredSlots,
        ?int $inquiryId = null,
    ): array {
        $normalizedCity = $this->availabilityService->normalizeCity($city);
        $vehicleCapacity = SystemSetting::vehicleCapacity();

        /** @var Collection<int, User> $qualifiedStaff */
        $qualifiedStaff = User::query()
            ->availableStaff()
            ->whereHas('services', fn (Builder $query) => $query->whereIn('services.id', $serviceIds))
            ->with(['services' => fn ($query) => $query
                ->whereIn('services.id', $serviceIds)
                ->select('services.id', 'services.service_name')])
            ->orderBy('id')
            ->get(['id']);

        $uniqueDates = collect($preferredSlots)->pluck('date')->unique()->values()->all();
        $windowCitiesByStaffDate = [];
        $windowTripsByDatePeriod = [];

        if ($uniqueDates !== []) {
            $lockedAppointments = Appointment::query()
                ->leftJoin('inquiries', 'appointments.inquiry_id', '=', 'inquiries.id')
                ->whereIn('appointments.status', Appointment::ACTIVE_STATUSES)
                ->whereNotNull('appointments.scheduled_date')
                ->where(function (Builder $query) use ($uniqueDates): void {
                    foreach ($uniqueDates as $date) {
                        $query->orWhereDate('appointments.scheduled_date', $date);
                    }
                })
                ->lockForUpdate()
                ->get([
                    'appointments.id',
                    'appointments.inquiry_id',
                    'appointments.user_id',
                    'appointments.scheduled_date',
                    'appointments.start_time',
                    'appointments.end_time',
                    'inquiries.city as inquiry_city',
                ]);

            $windowCitiesByStaffDate = $this->availabilityService->indexWindowCities($lockedAppointments);
            $windowTripsByDatePeriod = $this->availabilityService->indexWindowTrips($lockedAppointments);
        }

        $staffEntries = [];

        foreach ($qualifiedStaff as $staff) {
            $staffServiceIds = $staff->services
                ->pluck('id')
                ->map(fn (int|string $id): int => (int) $id)
                ->values()
                ->all();

            $openSlots = [];

            foreach ($preferredSlots as $slot) {
                $existingCities = $windowCitiesByStaffDate[$staff->id][$slot['date']][$slot['period']] ?? [];
                $slotType = $this->availabilityService->evaluateWindowState($existingCities, $normalizedCity);

                if ($slotType === null) {
                    continue;
                }

                $existingTrips = $windowTripsByDatePeriod[$slot['date']][$slot['period']] ?? [];

                if (! $this->availabilityService->canFitVehicleCapacity($existingTrips, $staff->id, $inquiryId, $vehicleCapacity)) {
                    continue;
                }

                $openSlots[] = [
                    'choice' => $slot['choice'],
                    'date' => $slot['date'],
                    'period' => $slot['period'],
                    'slot_type' => $slotType,
                    'existing_visit_count' => count($existingCities),
                ];
            }

            $staffEntries[] = [
                'staff_id' => $staff->id,
                'service_ids' => $staffServiceIds,
                'open_slots' => $openSlots,
            ];
        }

        return [
            'city' => trim($city),
            'normalized_city' => $normalizedCity,
            'preferred_slots' => $preferredSlots,
            'staff' => $staffEntries,
            'vehicle_capacity' => [
                'max_vehicles' => $vehicleCapacity,
                'window_trips' => $windowTripsByDatePeriod,
            ],
        ];
    }
}
