<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AppointmentAvailabilityService
{
    /**
     * Normalize a city/municipality name for exact case-insensitive proximity matching.
     */
    public function normalizeCity(?string $city): string
    {
        return mb_strtolower(trim((string) $city));
    }

    /**
     * Determine whether a target city can be scheduled into a staff member's arrival window.
     *
     * @param  list<string>  $existingNormalizedCities
     */
    public function evaluateWindowState(array $existingNormalizedCities, string $targetNormalizedCity): ?string
    {
        $visitCount = count($existingNormalizedCities);

        if ($visitCount === 0) {
            return 'free';
        }

        if (
            $visitCount === 1
            && $targetNormalizedCity !== ''
            && $existingNormalizedCities[0] !== ''
            && $existingNormalizedCities[0] === $targetNormalizedCity
        ) {
            return 'same_city_pair';
        }

        return null;
    }

    /**
     * Count the minimum number of vehicles required for active visits in one arrival window.
     *
     * Visits share a vehicle when they share a non-null staff_id (same-city pairing by 1 technician)
     * OR a non-null inquiry_id (split specialists visiting the same client site together).
     *
     * @param  list<array{staff_id: ?int, inquiry_id: ?int}>  $trips
     */
    public function countVehiclesUsed(array $trips): int
    {
        $count = count($trips);

        if ($count <= 1) {
            return $count;
        }

        $parent = range(0, $count - 1);

        $find = function (int $node) use (&$parent): int {
            while ($parent[$node] !== $node) {
                $parent[$node] = $parent[$parent[$node]];
                $node = $parent[$node];
            }

            return $node;
        };

        $union = function (int $a, int $b) use (&$parent, $find): void {
            $rootA = $find($a);
            $rootB = $find($b);

            if ($rootA !== $rootB) {
                $parent[$rootB] = $rootA;
            }
        };

        /** @var array<int, int> $firstByStaff */
        $firstByStaff = [];
        /** @var array<int, int> $firstByInquiry */
        $firstByInquiry = [];

        foreach ($trips as $index => $trip) {
            $staffId = $trip['staff_id'];
            $inquiryId = $trip['inquiry_id'];

            if ($staffId !== null) {
                if (isset($firstByStaff[$staffId])) {
                    $union($firstByStaff[$staffId], $index);
                } else {
                    $firstByStaff[$staffId] = $index;
                }
            }

            if ($inquiryId !== null) {
                if (isset($firstByInquiry[$inquiryId])) {
                    $union($firstByInquiry[$inquiryId], $index);
                } else {
                    $firstByInquiry[$inquiryId] = $index;
                }
            }
        }

        $roots = [];

        for ($i = 0; $i < $count; $i++) {
            $roots[$find($i)] = true;
        }

        return count($roots);
    }

    /**
     * Determine whether adding a candidate visit fits within the arrival window's vehicle capacity.
     *
     * @param  list<array{staff_id: ?int, inquiry_id: ?int}>  $existingTrips
     */
    public function canFitVehicleCapacity(
        array $existingTrips,
        ?int $candidateStaffId,
        ?int $candidateInquiryId,
        int $maxVehicles,
    ): bool {
        if ($maxVehicles <= 0) {
            return false;
        }

        $tripsWithCandidate = $existingTrips;
        $tripsWithCandidate[] = [
            'staff_id' => $candidateStaffId,
            'inquiry_id' => $candidateInquiryId,
        ];

        return $this->countVehiclesUsed($tripsWithCandidate) <= $maxVehicles;
    }

    /**
     * Gather verified staff skills, vehicle capacity, and arrival-window availability for an inquiry's requested services and slots.
     *
     * @param  array<int, int|string>  $serviceIds
     * @param  array<int, array{date: string, period: string, choice?: int}>  $preferredSlots
     * @return array{
     *     city: string,
     *     normalized_city: string,
     *     preferred_slots: list<array{choice: int, date: string, period: string}>,
     *     staff: list<array{
     *         staff_id: int,
     *         service_ids: list<int>,
     *         open_slots: list<array{choice: int, date: string, period: string, slot_type: string, existing_visit_count: int}>
     *     }>,
     *     services: list<array{service_id: int, qualified_staff_ids: list<int>, has_open_preferred_slot: bool}>,
     *     vehicle_capacity: array{
     *         max_vehicles: int,
     *         window_trips: array<string, array<string, list<array{staff_id: ?int, inquiry_id: ?int}>>>
     *     }
     * }
     */
    public function getVerifiedAvailability(
        array $serviceIds,
        string $city,
        array $preferredSlots,
        ?int $inquiryId = null,
    ): array {
        $uniqueServiceIds = $this->normalizeServiceIds($serviceIds);
        $normalizedCity = $this->normalizeCity($city);
        $normalizedSlots = $this->normalizePreferredSlots($preferredSlots);
        $vehicleCapacity = SystemSetting::vehicleCapacity();

        if ($uniqueServiceIds === []) {
            return [
                'city' => trim($city),
                'normalized_city' => $normalizedCity,
                'preferred_slots' => $normalizedSlots,
                'staff' => [],
                'services' => [],
                'vehicle_capacity' => [
                    'max_vehicles' => $vehicleCapacity,
                    'window_trips' => [],
                ],
            ];
        }

        /** @var Collection<int, User> $qualifiedStaff */
        $qualifiedStaff = User::query()
            ->availableStaff()
            ->whereHas('services', fn (Builder $query) => $query->whereIn('services.id', $uniqueServiceIds))
            ->with(['services' => fn ($query) => $query
                ->whereIn('services.id', $uniqueServiceIds)
                ->select('services.id', 'services.service_name')])
            ->orderBy('id')
            ->get(['id']);

        $uniqueDates = collect($normalizedSlots)->pluck('date')->unique()->values()->all();
        [$windowCitiesByStaffDate, $windowTripsByDatePeriod] = $this->loadWindowDataForDates($uniqueDates);

        $staffEntries = [];
        $qualifiedByService = [];
        $openPreferredByService = [];

        foreach ($uniqueServiceIds as $serviceId) {
            $qualifiedByService[$serviceId] = [];
            $openPreferredByService[$serviceId] = false;
        }

        foreach ($qualifiedStaff as $staff) {
            $staffServiceIds = $staff->services
                ->pluck('id')
                ->map(fn (int|string $id): int => (int) $id)
                ->values()
                ->all();

            foreach ($staffServiceIds as $serviceId) {
                $qualifiedByService[$serviceId][] = $staff->id;
            }

            $openSlots = [];

            foreach ($normalizedSlots as $slot) {
                $existingCities = $windowCitiesByStaffDate[$staff->id][$slot['date']][$slot['period']] ?? [];
                $slotType = $this->evaluateWindowState($existingCities, $normalizedCity);

                if ($slotType === null) {
                    continue;
                }

                $existingTrips = $windowTripsByDatePeriod[$slot['date']][$slot['period']] ?? [];

                if (! $this->canFitVehicleCapacity($existingTrips, $staff->id, $inquiryId, $vehicleCapacity)) {
                    continue;
                }

                $openSlots[] = [
                    'choice' => $slot['choice'],
                    'date' => $slot['date'],
                    'period' => $slot['period'],
                    'slot_type' => $slotType,
                    'existing_visit_count' => count($existingCities),
                ];

                foreach ($staffServiceIds as $serviceId) {
                    $openPreferredByService[$serviceId] = true;
                }
            }

            $staffEntries[] = [
                'staff_id' => $staff->id,
                'service_ids' => $staffServiceIds,
                'open_slots' => $openSlots,
            ];
        }

        $serviceSummaries = [];

        foreach ($uniqueServiceIds as $serviceId) {
            $serviceSummaries[] = [
                'service_id' => $serviceId,
                'qualified_staff_ids' => $qualifiedByService[$serviceId],
                'has_open_preferred_slot' => $openPreferredByService[$serviceId],
            ];
        }

        return [
            'city' => trim($city),
            'normalized_city' => $normalizedCity,
            'preferred_slots' => $normalizedSlots,
            'staff' => $staffEntries,
            'services' => $serviceSummaries,
            'vehicle_capacity' => [
                'max_vehicles' => $vehicleCapacity,
                'window_trips' => $windowTripsByDatePeriod,
            ],
        ];
    }

    /**
     * Suggest upcoming slots where ONE multi-skilled staff member can handle all requested services in a single visit.
     *
     * Executes at most 2 SQL queries (zero queries inside date loops).
     *
     * @param  array<int, int|string>  $serviceIds
     * @return list<array{
     *     date: string,
     *     formatted_date: string,
     *     period: string,
     *     label: string,
     *     slot_type: string,
     *     available_staff_ids: list<int>
     * }>
     */
    public function getSingleAppointmentSuggestions(
        array $serviceIds,
        string $city,
        int $limit = 5,
        int $lookaheadDays = 14,
        ?int $inquiryId = null,
    ): array {
        $uniqueServiceIds = $this->normalizeServiceIds($serviceIds);
        $normalizedCity = $this->normalizeCity($city);
        $vehicleCapacity = SystemSetting::vehicleCapacity();

        if ($uniqueServiceIds === [] || $limit <= 0 || $lookaheadDays <= 0) {
            return [];
        }

        // Query 1: Active available staff holding ALL requested services.
        /** @var list<int> $qualifiedStaffIds */
        $qualifiedStaffIds = User::query()
            ->availableStaff()
            ->whereHas(
                'services',
                fn (Builder $query) => $query->whereIn('services.id', $uniqueServiceIds),
                '=',
                count($uniqueServiceIds),
            )
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->all();

        if ($qualifiedStaffIds === []) {
            return [];
        }

        $startDay = CarbonImmutable::today()->addDay();
        $endDay = $startDay->addDays($lookaheadDays - 1);

        // Query 2: All active appointments across the entire lookahead range joined with inquiries.city.
        [$windowCitiesByStaffDate, $windowTripsByDatePeriod] = $this->loadWindowDataForRange(
            $startDay->toDateString(),
            $endDay->toDateString(),
        );

        $suggestions = [];

        for ($offset = 0; $offset < $lookaheadDays; $offset++) {
            $day = $startDay->addDays($offset);

            if ($day->isSunday()) {
                continue;
            }

            $dateString = $day->toDateString();

            foreach (Appointment::SLOT_TIMES as $period => $times) {
                $matchingStaffIds = [];
                $bestSlotType = null;
                $existingTrips = $windowTripsByDatePeriod[$dateString][$period] ?? [];

                foreach ($qualifiedStaffIds as $staffId) {
                    $existingCities = $windowCitiesByStaffDate[$staffId][$dateString][$period] ?? [];
                    $slotType = $this->evaluateWindowState($existingCities, $normalizedCity);

                    if ($slotType === null) {
                        continue;
                    }

                    if (! $this->canFitVehicleCapacity($existingTrips, $staffId, $inquiryId, $vehicleCapacity)) {
                        continue;
                    }

                    $matchingStaffIds[] = $staffId;

                    if ($bestSlotType === null || $slotType === 'free') {
                        $bestSlotType = $slotType;
                    }
                }

                if ($matchingStaffIds === []) {
                    continue;
                }

                $suggestions[] = [
                    'date' => $dateString,
                    'formatted_date' => $day->format('D, M j, Y'),
                    'period' => $period,
                    'label' => $times['label'],
                    'slot_type' => $bestSlotType ?? 'free',
                    'available_staff_ids' => $matchingStaffIds,
                ];

                if (count($suggestions) >= $limit) {
                    return $suggestions;
                }
            }
        }

        return $suggestions;
    }

    /**
     * Return open upcoming slots for a single specialty service (e.g., when scheduling an unassigned appointment).
     *
     * @return list<array{
     *     date: string,
     *     formatted_date: string,
     *     period: string,
     *     label: string,
     *     slot_type: string,
     *     available_staff_ids: list<int>
     * }>
     */
    public function getOpenSlotsForService(
        int $serviceId,
        string $city,
        int $lookaheadDays = 14,
        ?int $inquiryId = null,
    ): array {
        if ($serviceId <= 0 || $lookaheadDays <= 0) {
            return [];
        }

        return $this->getSingleAppointmentSuggestions(
            [$serviceId],
            $city,
            $lookaheadDays * count(Appointment::SLOT_TIMES),
            $lookaheadDays,
            $inquiryId,
        );
    }

    /**
     * Find upcoming arrival windows that have reached company vehicle capacity and any unassigned bookings requesting them.
     *
     * @return array{
     *     full_windows: list<array{
     *         date: string,
     *         formatted_date: string,
     *         period: string,
     *         window_label: string,
     *         vehicles_used: int,
     *         max_vehicles: int,
     *         affected_appointments: list<array{
     *             appointment_id: int,
     *             inquiry_id: int,
     *             client_name: string,
     *             client_email: string,
     *             city: string,
     *             services: string,
     *             choice_label: string,
     *             waiting_label: string,
     *             needs_follow_up: bool,
     *             date_reminder_count: int,
     *             date_reminder_sent_at_formatted: ?string
     *         }>
     *     }>,
     *     affected_count: int,
     *     full_window_count: int
     * }
     */
    public function getFullVehicleWindowAlerts(): array
    {
        $maxVehicles = SystemSetting::vehicleCapacity();
        $today = CarbonImmutable::today()->toDateString();

        $activeAppointments = Appointment::query()
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->whereNotNull('scheduled_date')
            ->whereDate('scheduled_date', '>=', $today)
            ->get(['id', 'inquiry_id', 'user_id', 'scheduled_date', 'start_time', 'end_time']);

        $windowTripsByDatePeriod = $this->indexWindowTrips($activeAppointments);
        ksort($windowTripsByDatePeriod);

        $fullWindowsByKey = [];
        $fullDates = [];

        foreach ($windowTripsByDatePeriod as $date => $periods) {
            foreach (Appointment::SLOT_TIMES as $period => $times) {
                $trips = $periods[$period] ?? [];

                if ($trips === []) {
                    continue;
                }

                $vehiclesUsed = $this->countVehiclesUsed($trips);

                if ($vehiclesUsed < $maxVehicles) {
                    continue;
                }

                $fullDates[$date] = true;
                $fullWindowsByKey["{$date}|{$period}"] = [
                    'date' => $date,
                    'formatted_date' => CarbonImmutable::parse($date)->format('D, M j, Y'),
                    'period' => $period,
                    'window_label' => $times['label'],
                    'vehicles_used' => $vehiclesUsed,
                    'max_vehicles' => $maxVehicles,
                    'affected_appointments' => [],
                ];
            }
        }

        if ($fullWindowsByKey === []) {
            return [
                'full_windows' => [],
                'affected_count' => 0,
                'full_window_count' => 0,
            ];
        }

        $targetDates = array_keys($fullDates);

        $unassignedAppointments = Appointment::query()
            ->with(['client', 'inquiry.services', 'services'])
            ->where('status', 'unassigned')
            ->whereHas('inquiry', function (Builder $query) use ($targetDates): void {
                $query->where(function (Builder $dateQuery) use ($targetDates): void {
                    foreach ($targetDates as $date) {
                        $dateQuery->orWhereDate('first_date_choice', $date)
                            ->orWhereDate('second_date_choice', $date);
                    }
                });
            })
            ->orderBy('id')
            ->get();

        $affectedAppointmentIds = [];
        $seenInWindow = [];

        foreach ($unassignedAppointments as $appointment) {
            $inquiry = $appointment->inquiry;

            if ($inquiry === null) {
                continue;
            }

            $preferredPeriods = match ($inquiry->preferred_time) {
                'morning' => ['morning'],
                'afternoon' => ['afternoon'],
                default => array_keys(Appointment::SLOT_TIMES),
            };

            $choices = [];

            if ($inquiry->first_date_choice !== null) {
                $choices[] = [
                    'date' => $inquiry->first_date_choice->toDateString(),
                    'label' => __('1st Choice'),
                ];
            }

            if ($inquiry->second_date_choice !== null) {
                $choices[] = [
                    'date' => $inquiry->second_date_choice->toDateString(),
                    'label' => __('2nd Choice'),
                ];
            }

            $serviceLabel = ($appointment->services->isNotEmpty() ? $appointment->services : $inquiry->services)
                ->pluck('service_name')
                ->join(', ') ?: __('General Inquiry');

            foreach ($choices as $choice) {
                foreach ($preferredPeriods as $period) {
                    $windowKey = "{$choice['date']}|{$period}";

                    if (! isset($fullWindowsByKey[$windowKey])) {
                        continue;
                    }

                    $dedupeKey = "{$windowKey}|{$appointment->id}";

                    if (isset($seenInWindow[$dedupeKey])) {
                        continue;
                    }

                    $seenInWindow[$dedupeKey] = true;
                    $affectedAppointmentIds[$appointment->id] = true;

                    $fullWindowsByKey[$windowKey]['affected_appointments'][] = [
                        'appointment_id' => $appointment->id,
                        'inquiry_id' => $inquiry->id,
                        'client_name' => $appointment->client?->name ?? __('Client'),
                        'client_email' => (string) ($appointment->client?->email ?? ''),
                        'city' => (string) ($inquiry->city ?? ''),
                        'services' => $serviceLabel,
                        'choice_label' => $choice['label'],
                        'waiting_label' => $appointment->waitingDurationLabel(),
                        'needs_follow_up' => $appointment->needsDateFollowUp(),
                        'date_reminder_count' => (int) $appointment->date_reminder_count,
                        'date_reminder_sent_at_formatted' => $appointment->date_reminder_sent_at?->format('M j, g:i A'),
                    ];
                }
            }
        }

        $fullWindows = array_values($fullWindowsByKey);

        usort($fullWindows, static function (array $a, array $b): int {
            $aHasWaiting = $a['affected_appointments'] !== [] ? 1 : 0;
            $bHasWaiting = $b['affected_appointments'] !== [] ? 1 : 0;

            if ($aHasWaiting !== $bHasWaiting) {
                return $aHasWaiting <=> $bHasWaiting;
            }

            $dateComparison = strcmp($a['date'], $b['date']);

            if ($dateComparison !== 0) {
                return $dateComparison;
            }

            return ($a['period'] === 'morning' ? 0 : 1) <=> ($b['period'] === 'morning' ? 0 : 1);
        });

        return [
            'full_windows' => $fullWindows,
            'affected_count' => count($affectedAppointmentIds),
            'full_window_count' => count($fullWindows),
        ];
    }

    /**
     * Build a lookup map [staff_id][date][period] => list<normalized_city> from a collection of joined appointments.
     *
     * @param  iterable<int, Appointment>  $appointments
     * @return array<int, array<string, array<string, list<string>>>>
     */
    public function indexWindowCities(iterable $appointments): array
    {
        $map = [];

        foreach ($appointments as $appointment) {
            if (
                $appointment->user_id === null
                || $appointment->scheduled_date === null
                || $appointment->start_time === null
                || $appointment->end_time === null
            ) {
                continue;
            }

            $staffId = (int) $appointment->user_id;
            $date = $appointment->scheduled_date->toDateString();
            $normalizedCity = $this->normalizeCity((string) $appointment->getAttribute('inquiry_city'));

            foreach (Appointment::SLOT_TIMES as $period => $times) {
                if ($appointment->start_time < $times['end'] && $appointment->end_time > $times['start']) {
                    $map[$staffId][$date][$period][] = $normalizedCity;
                }
            }
        }

        return $map;
    }

    /**
     * Build a lookup map [date][period] => list<{staff_id: ?int, inquiry_id: ?int}> across active scheduled appointments.
     *
     * @param  iterable<int, Appointment>  $appointments
     * @return array<string, array<string, list<array{staff_id: ?int, inquiry_id: ?int}>>>
     */
    public function indexWindowTrips(iterable $appointments): array
    {
        $map = [];

        foreach ($appointments as $appointment) {
            if (
                $appointment->scheduled_date === null
                || $appointment->start_time === null
                || $appointment->end_time === null
            ) {
                continue;
            }

            $date = $appointment->scheduled_date->toDateString();
            $trip = [
                'staff_id' => $appointment->user_id !== null ? (int) $appointment->user_id : null,
                'inquiry_id' => $appointment->inquiry_id !== null ? (int) $appointment->inquiry_id : null,
            ];

            foreach (Appointment::SLOT_TIMES as $period => $times) {
                if ($appointment->start_time < $times['end'] && $appointment->end_time > $times['start']) {
                    $map[$date][$period][] = $trip;
                }
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $dates
     * @return array{
     *     0: array<int, array<string, array<string, list<string>>>>,
     *     1: array<string, array<string, list<array{staff_id: ?int, inquiry_id: ?int}>>>
     * }
     */
    protected function loadWindowDataForDates(array $dates): array
    {
        if ($dates === []) {
            return [[], []];
        }

        $appointments = Appointment::query()
            ->leftJoin('inquiries', 'appointments.inquiry_id', '=', 'inquiries.id')
            ->whereIn('appointments.status', Appointment::ACTIVE_STATUSES)
            ->whereNotNull('appointments.scheduled_date')
            ->where(function (Builder $query) use ($dates): void {
                foreach ($dates as $date) {
                    $query->orWhereDate('appointments.scheduled_date', $date);
                }
            })
            ->get([
                'appointments.id',
                'appointments.inquiry_id',
                'appointments.user_id',
                'appointments.scheduled_date',
                'appointments.start_time',
                'appointments.end_time',
                'inquiries.city as inquiry_city',
            ]);

        return [
            $this->indexWindowCities($appointments),
            $this->indexWindowTrips($appointments),
        ];
    }

    /**
     * @return array{
     *     0: array<int, array<string, array<string, list<string>>>>,
     *     1: array<string, array<string, list<array{staff_id: ?int, inquiry_id: ?int}>>>
     * }
     */
    protected function loadWindowDataForRange(string $startDate, string $endDate): array
    {
        $appointments = Appointment::query()
            ->leftJoin('inquiries', 'appointments.inquiry_id', '=', 'inquiries.id')
            ->whereIn('appointments.status', Appointment::ACTIVE_STATUSES)
            ->whereNotNull('appointments.scheduled_date')
            ->whereDate('appointments.scheduled_date', '>=', $startDate)
            ->whereDate('appointments.scheduled_date', '<=', $endDate)
            ->get([
                'appointments.id',
                'appointments.inquiry_id',
                'appointments.user_id',
                'appointments.scheduled_date',
                'appointments.start_time',
                'appointments.end_time',
                'inquiries.city as inquiry_city',
            ]);

        return [
            $this->indexWindowCities($appointments),
            $this->indexWindowTrips($appointments),
        ];
    }

    /**
     * @param  array<int, int|string>  $serviceIds
     * @return list<int>
     */
    public function normalizeServiceIds(array $serviceIds): array
    {
        return collect($serviceIds)
            ->map(fn (int|string $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{date: string, period: string, choice?: int}>  $preferredSlots
     * @return list<array{choice: int, date: string, period: string}>
     */
    public function normalizePreferredSlots(array $preferredSlots): array
    {
        $normalized = [];
        $seen = [];

        foreach (array_values($preferredSlots) as $index => $slot) {
            $date = trim((string) ($slot['date'] ?? ''));
            $period = trim((string) ($slot['period'] ?? ''));

            if ($date === '' || ! isset(Appointment::SLOT_TIMES[$period])) {
                continue;
            }

            $key = "{$date}|{$period}";

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            $normalized[] = [
                'choice' => isset($slot['choice']) ? (int) $slot['choice'] : ($index + 1),
                'date' => $date,
                'period' => $period,
            ];
        }

        usort($normalized, fn (array $a, array $b): int => $a['choice'] <=> $b['choice']);

        return $normalized;
    }
}
