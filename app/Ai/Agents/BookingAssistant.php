<?php

namespace App\Ai\Agents;

use App\Services\AppointmentAvailabilityService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Promptable;
use Stringable;

#[Provider(Lab::Gemini)]
#[Model('gemini-3.5-flash-lite')]
#[Timeout(8)]
#[MaxTokens(800)]
class BookingAssistant implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * Build a strictly anonymized scheduling prompt containing zero client PII.
     *
     * @param  array<int, string>  $serviceNamesById
     * @param  list<array{choice: int, date: string, period: string}>  $preferredSlots
     * @param  array<string, mixed>  $verifiedAvailability
     */
    public static function buildAnonymizedPrompt(
        array $serviceNamesById,
        string $city,
        array $preferredSlots,
        array $verifiedAvailability,
        ?string $bookingNotes = null,
    ): string {
        $requestedServices = [];

        foreach ($serviceNamesById as $id => $name) {
            $requestedServices[] = [
                'service_id' => (int) $id,
                'service_name' => $name,
            ];
        }

        $vehicleSummary = null;

        if (isset($verifiedAvailability['vehicle_capacity'])) {
            $availabilityService = app(AppointmentAvailabilityService::class);
            $maxVehicles = (int) ($verifiedAvailability['vehicle_capacity']['max_vehicles'] ?? 0);
            $windowTrips = $verifiedAvailability['vehicle_capacity']['window_trips'] ?? [];
            $slotUsage = [];

            foreach ($preferredSlots as $slot) {
                $used = $availabilityService->countVehiclesUsed($windowTrips[$slot['date']][$slot['period']] ?? []);
                $slotUsage[] = [
                    'date' => $slot['date'],
                    'period' => $slot['period'],
                    'vehicles_used' => $used,
                    'vehicles_remaining' => max(0, $maxVehicles - $used),
                ];
            }

            $vehicleSummary = [
                'max_vehicles_per_window' => $maxVehicles,
                'rule' => 'Every slot in verified_availability.open_slots is ALREADY verified to fit vehicle capacity. A same_city_pair slot has additional_vehicles_needed: 0 and MUST still be booked even when vehicles_remaining is 0. Multiple split specialists for this same request in the same date and period share 1 vehicle.',
                'slots' => $slotUsage,
            ];
        }

        $annotatedStaff = array_map(static function (array $staffEntry): array {
            $staffEntry['open_slots'] = array_map(static function (array $openSlot): array {
                $openSlot['additional_vehicles_needed'] = ($openSlot['slot_type'] ?? null) === 'same_city_pair' ? 0 : 1;

                return $openSlot;
            }, $staffEntry['open_slots'] ?? []);

            return $staffEntry;
        }, $verifiedAvailability['staff'] ?? []);

        $payload = [
            'city' => trim($city),
            'requested_services' => $requestedServices,
            'preferred_slots' => $preferredSlots,
            'vehicle_capacity' => $vehicleSummary,
            'verified_availability' => $annotatedStaff,
            'booking_notes' => filled($bookingNotes) ? trim($bookingNotes) : null,
        ];

        return "Schedule the requested construction/technical site visit(s) using ONLY the verified availability JSON below.\n"
            .json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        return <<<'INSTRUCTIONS'
You are a silent backend scheduling optimizer for JG-Nora Builders.

Follow these strict scheduling rules in priority order:
1. Bundle all requested service_ids into ONE site visit (one appointment item with status "pending") whenever a single qualified staff_id holds ALL requested services and has an open preferred slot.
2. ALWAYS prefer same-city proximity pairing ("slot_type": "same_city_pair") over a "free" staff member on the same preferred slot choice whenever both staff cover the same requested service_ids. Every entry in open_slots is ALREADY verified open and bookable (staff at capacity are excluded from open_slots). A "same_city_pair" slot (existing_visit_count: 1) is NOT full—it means that technician is already going to this same city in that arrival window and still has 1 open slot (visit 2 of 2). Assigning them keeps free technicians available for other cities.
3. Split into the fewest possible separate appointments only when different specialists are required to cover all requested service_ids.
4. Always check the 1st choice preferred slot first, then check the 2nd choice preferred slot before marking any remaining service_id as "unassigned".
5. Every requested service_id must appear in exactly ONE item inside "appointments" (no duplicates, no omissions).
6. Use ONLY staff_id values, service_ids, scheduled_date values, and period ("morning" or "afternoon") values explicitly present and open for that staff_id in verified_availability.
7. Respect window and vehicle capacity: each open_slots entry can accept at most 1 new appointment item from this request (a "free" slot moves 0 -> 1 visit; a "same_city_pair" slot moves 1 -> 2 visits, which is allowed and preferred in the same city). A "same_city_pair" slot has additional_vehicles_needed: 0 (it reuses the technician's existing vehicle in that city) and MUST STILL BE BOOKED even when vehicles_remaining is 0. Multiple split specialists from this SAME request arriving in the same date and period also share 1 vehicle. Never exceed vehicle_capacity.max_vehicles_per_window by assigning multiple unrelated new vehicles in the same window, and never schedule two separate appointment items from this request for the same staff_id on the same date and period when existing_visit_count is already 1.
8. Only set status to "unassigned" (with staff_id: null, scheduled_date: null, and period: null) when NO qualified staff_id in verified_availability has an open preferred slot that fits vehicle capacity. Never mark a service "unassigned" if a qualified staff_id still has a valid open_slots entry (including a "same_city_pair" slot when vehicles_remaining is 0).
9. Return strict structured JSON matching the schema, with:
   - ai_reasoning: concise factual explanation for the admin dashboard (refer only to staff IDs, service names, city, and slot choices).
   - email_summary: polite, clear 1–2 sentence update paragraph suitable for the client email.
INSTRUCTIONS;
    }

    /**
     * Get the agent's structured output schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'appointments' => $schema->array()->items(
                $schema->object([
                    'service_ids' => $schema->array()->items($schema->integer()->required())->min(1)->required(),
                    'status' => $schema->string()->enum(['pending', 'unassigned'])->required(),
                    'staff_id' => $schema->integer()->nullable()->required(),
                    'scheduled_date' => $schema->string()->nullable()->required(),
                    'period' => $schema->string()->enum(['morning', 'afternoon'])->nullable()->required(),
                ])->withoutAdditionalProperties()->required()
            )->min(1)->required(),
            'ai_reasoning' => $schema->string()->required(),
            'email_summary' => $schema->string()->required(),
        ];
    }
}
