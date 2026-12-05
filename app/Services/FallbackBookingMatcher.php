<?php

namespace App\Services;

use App\Models\SystemSetting;

class FallbackBookingMatcher
{
    public function __construct(
        public AppointmentAvailabilityService $availabilityService,
    ) {}

    /**
     * Deterministic bundle-first, location-aware greedy matcher used when the AI assistant is skipped, fails, or returns an invalid plan.
     *
     * @param  array<int, int|string>  $serviceIds
     * @param  array<int, array{date: string, period: string, choice?: int}>  $preferredSlots
     * @param  array{
     *     city: string,
     *     normalized_city: string,
     *     preferred_slots: list<array{choice: int, date: string, period: string}>,
     *     staff: list<array{
     *         staff_id: int,
     *         service_ids: list<int>,
     *         open_slots: list<array{choice: int, date: string, period: string, slot_type: string, existing_visit_count: int}>
     *     }>,
     *     services?: list<array{service_id: int, qualified_staff_ids: list<int>, has_open_preferred_slot: bool}>,
     *     vehicle_capacity?: array{
     *         max_vehicles: int,
     *         window_trips: array<string, array<string, list<array{staff_id: ?int, inquiry_id: ?int}>>>
     *     }
     * }  $verifiedAvailability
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
    public function match(
        array $serviceIds,
        string $city,
        array $preferredSlots,
        array $verifiedAvailability,
        ?int $inquiryId = null,
    ): array {
        $remainingServices = collect($serviceIds)
            ->map(fn (int|string $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $normalizedCity = $verifiedAvailability['normalized_city'] ?? mb_strtolower(trim($city));
        $orderedSlots = $verifiedAvailability['preferred_slots'] ?? [];
        $staffPool = $verifiedAvailability['staff'] ?? [];
        $maxVehicles = (int) ($verifiedAvailability['vehicle_capacity']['max_vehicles'] ?? SystemSetting::vehicleCapacity());
        /** @var array<string, array<string, list<array{staff_id: ?int, inquiry_id: ?int}>>> $simulatedWindowTrips */
        $simulatedWindowTrips = $verifiedAvailability['vehicle_capacity']['window_trips'] ?? [];

        /** @var array<string, array{visit_count: int, city: string}> $slotLedger */
        $slotLedger = [];

        foreach ($staffPool as $staff) {
            foreach ($staff['open_slots'] as $openSlot) {
                $key = $this->slotKey($staff['staff_id'], $openSlot['date'], $openSlot['period']);
                $slotLedger[$key] = [
                    'visit_count' => (int) $openSlot['existing_visit_count'],
                    'city' => $openSlot['slot_type'] === 'same_city_pair' ? $normalizedCity : '',
                ];
            }
        }

        $plannedAppointments = [];

        foreach ($orderedSlots as $slot) {
            while ($remainingServices !== []) {
                $windowTrips = $simulatedWindowTrips[$slot['date']][$slot['period']] ?? [];

                $bestCandidate = $this->pickBestStaffForSlot(
                    $staffPool,
                    $slotLedger,
                    $remainingServices,
                    $slot['date'],
                    $slot['period'],
                    $normalizedCity,
                    $windowTrips,
                    $inquiryId,
                    $maxVehicles,
                );

                if ($bestCandidate === null) {
                    break;
                }

                $plannedAppointments[] = [
                    'service_ids' => $bestCandidate['covered_service_ids'],
                    'status' => 'pending',
                    'staff_id' => $bestCandidate['staff_id'],
                    'scheduled_date' => $slot['date'],
                    'period' => $slot['period'],
                ];

                $ledgerKey = $this->slotKey($bestCandidate['staff_id'], $slot['date'], $slot['period']);
                $slotLedger[$ledgerKey] = [
                    'visit_count' => ($slotLedger[$ledgerKey]['visit_count'] ?? 0) + 1,
                    'city' => $normalizedCity,
                ];
                $simulatedWindowTrips[$slot['date']][$slot['period']][] = [
                    'staff_id' => $bestCandidate['staff_id'],
                    'inquiry_id' => $inquiryId,
                ];

                $remainingServices = array_values(array_diff(
                    $remainingServices,
                    $bestCandidate['covered_service_ids'],
                ));
            }
        }

        if ($remainingServices !== []) {
            foreach ($this->buildUnassignedGroups($remainingServices, $staffPool) as $group) {
                $plannedAppointments[] = [
                    'service_ids' => $group,
                    'status' => 'unassigned',
                    'staff_id' => null,
                    'scheduled_date' => null,
                    'period' => null,
                ];
            }
        }

        [$reasoning, $emailSummary] = $this->summarizePlan($plannedAppointments, $city);

        return [
            'booking_source' => 'fallback',
            'appointments' => $plannedAppointments,
            'ai_reasoning' => $reasoning,
            'email_summary' => $emailSummary,
        ];
    }

    /**
     * @param  list<array{
     *     staff_id: int,
     *     service_ids: list<int>,
     *     open_slots: list<array{choice: int, date: string, period: string, slot_type: string, existing_visit_count: int}>
     * }>  $staffPool
     * @param  array<string, array{visit_count: int, city: string}>  $slotLedger
     * @param  list<int>  $remainingServices
     * @param  list<array{staff_id: ?int, inquiry_id: ?int}>  $windowTrips
     * @return array{staff_id: int, covered_service_ids: list<int>}|null
     */
    protected function pickBestStaffForSlot(
        array $staffPool,
        array $slotLedger,
        array $remainingServices,
        string $date,
        string $period,
        string $normalizedCity,
        array $windowTrips,
        ?int $inquiryId,
        int $maxVehicles,
    ): ?array {
        $candidates = [];

        foreach ($staffPool as $staff) {
            $ledgerKey = $this->slotKey($staff['staff_id'], $date, $period);

            if (! isset($slotLedger[$ledgerKey])) {
                continue;
            }

            $slotState = $slotLedger[$ledgerKey];

            if (! $this->canAcceptVisit($slotState['visit_count'], $slotState['city'], $normalizedCity)) {
                continue;
            }

            if (! $this->availabilityService->canFitVehicleCapacity($windowTrips, $staff['staff_id'], $inquiryId, $maxVehicles)) {
                continue;
            }

            $covered = array_values(array_intersect($staff['service_ids'], $remainingServices));

            if ($covered === []) {
                continue;
            }

            $isSameCityPair = $slotState['visit_count'] === 1
                && $normalizedCity !== ''
                && $slotState['city'] === $normalizedCity;

            $candidates[] = [
                'staff_id' => $staff['staff_id'],
                'covered_service_ids' => $covered,
                'coverage_count' => count($covered),
                'covers_all' => count($covered) === count($remainingServices) ? 1 : 0,
                'same_city_pair' => $isSameCityPair ? 1 : 0,
                'existing_visit_count' => $slotState['visit_count'],
            ];
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, function (array $a, array $b): int {
            if ($a['covers_all'] !== $b['covers_all']) {
                return $b['covers_all'] <=> $a['covers_all'];
            }

            if ($a['coverage_count'] !== $b['coverage_count']) {
                return $b['coverage_count'] <=> $a['coverage_count'];
            }

            if ($a['same_city_pair'] !== $b['same_city_pair']) {
                return $b['same_city_pair'] <=> $a['same_city_pair'];
            }

            if ($a['existing_visit_count'] !== $b['existing_visit_count']) {
                return $a['existing_visit_count'] <=> $b['existing_visit_count'];
            }

            return $a['staff_id'] <=> $b['staff_id'];
        });

        return [
            'staff_id' => $candidates[0]['staff_id'],
            'covered_service_ids' => $candidates[0]['covered_service_ids'],
        ];
    }

    protected function canAcceptVisit(int $visitCount, string $existingCity, string $targetCity): bool
    {
        if ($visitCount === 0) {
            return true;
        }

        return $visitCount === 1 && $targetCity !== '' && $existingCity === $targetCity;
    }

    /**
     * Group remaining unscheduled services by maximal staff skill coverage so unassigned records reflect minimal visits.
     *
     * @param  list<int>  $remainingServices
     * @param  list<array{staff_id: int, service_ids: list<int>, open_slots: list<mixed>}>  $staffPool
     * @return list<list<int>>
     */
    protected function buildUnassignedGroups(array $remainingServices, array $staffPool): array
    {
        $groups = [];
        $pending = $remainingServices;

        while ($pending !== []) {
            $bestGroup = [];

            foreach ($staffPool as $staff) {
                $covered = array_values(array_intersect($staff['service_ids'], $pending));

                if (count($covered) > count($bestGroup)) {
                    $bestGroup = $covered;
                }
            }

            if ($bestGroup === []) {
                $groups[] = [array_shift($pending)];

                continue;
            }

            $groups[] = $bestGroup;
            $pending = array_values(array_diff($pending, $bestGroup));
        }

        return $groups;
    }

    /**
     * @param  list<array{service_ids: list<int>, status: string, staff_id: ?int, scheduled_date: ?string, period: ?string}>  $appointments
     * @return array{0: string, 1: string}
     */
    protected function summarizePlan(array $appointments, string $city): array
    {
        $scheduledCount = collect($appointments)->where('status', 'pending')->count();
        $unassignedCount = collect($appointments)->where('status', 'unassigned')->count();
        $locationNote = trim($city) !== '' ? ' for '.trim($city) : '';

        if ($scheduledCount > 0 && $unassignedCount === 0) {
            $visitWord = $scheduledCount === 1 ? '1 bundled visit' : "{$scheduledCount} coordinated specialist visits";

            return [
                "Deterministic fallback matcher scheduled {$visitWord}{$locationNote}.",
                "We scheduled your visit{$locationNote} based on technician availability and skills.",
            ];
        }

        if ($scheduledCount > 0 && $unassignedCount > 0) {
            return [
                "Deterministic fallback matcher scheduled {$scheduledCount} visit(s){$locationNote} and marked {$unassignedCount} item(s) unassigned due to full preferred slots.",
                "Part of your request{$locationNote} is scheduled, while remaining services await your preferred open date via your booking link.",
            ];
        }

        return [
            "No qualified staff had an open preferred slot{$locationNote}; saved {$unassignedCount} unassigned request(s).",
            'Your preferred dates were full for the requested specialties. Please choose an available date using your booking management link.',
        ];
    }

    protected function slotKey(int $staffId, string $date, string $period): string
    {
        return "{$staffId}|{$date}|{$period}";
    }
}
