<?php

namespace App\Http\Controllers;

use App\Mail\BookingUpdateMail;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Notification;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class InquiryController extends Controller
{
    private const SLOT_FORMAT = 'Y-m-d';

    private const SLOT_TIMES = [
        'morning' => [
            'start' => '08:00',
            'end' => '12:00',
        ],
        'afternoon' => [
            'start' => '13:00',
            'end' => '17:00',
        ],
    ];

    public function create()
    {
        $services = Service::orderBy('service_name')->get();

        return view(
            'inquiry.create',
            [
                'services' => $services,
            ]
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:50',
            'address' => 'required|string|max:500',
            'services' => 'required|array|min:1',
            'services.*' => 'exists:services,id',
            'first_date' => 'required|date|after:today',
            'second_date' => 'nullable|date|after:today|different:first_date',
            'preferred_time' => 'required|in:morning,afternoon,anytime',
            'job_description' => 'required|string',
        ], [
            'services.required' => 'Please select at least one service.',
            'services.min' => 'Please select at least one service.',
        ]);

        $preference = $validated['preferred_time'];

        // get if moring or afternoon the preferred time
        $period = $preference === 'anytime'
            ? collect(array_keys(self::SLOT_TIMES))->shuffle()->first()
            : $preference;

        // transform the 2 choices to carbon
        $choices = array_values(array_filter([
            Carbon::parse($validated['first_date']),
            filled($validated['second_date'] ?? null) ? Carbon::parse($validated['second_date']) : null,
        ]));

        [$client, $inquiry] = DB::transaction(function () use ($period, $validated, $choices) {
            $client = Client::updateOrCreate(
                ['email' => $validated['email']],
                [
                    'name' => $validated['name'],
                    'phone' => $validated['phone'],
                    'address' => $validated['address'],
                ]
            );

            $inquiry = Inquiry::create([
                'client_id' => $client->id,
                'first_date_choice' => $choices[0],
                'second_date_choice' => $choices[1] ?? $choices[0],
                'preferred_time' => $period,
                'job_description' => $validated['job_description'],
                'status' => 'pending',
            ]);

            $inquiry->services()->attach($validated['services']);

            return [$client, $inquiry];
        });

        $availableStaffCount = User::query()
            ->availableStaff()
            ->count();

        if ($availableStaffCount === 0) {
            $appointment = null;
        } else {
            // 3. Ask Gemini AI to pick the slot (runs OUTSIDE the transaction)
            $busySlots = $this->busySlots($availableStaffCount);

            // Fall back to plain PHP if AI fails or returns an invalid slot
            $winner = $this->evaluateSlotWithAI($choices, $busySlots, $period)
                ?? $this->firstFreeChoice($choices, $busySlots, $period);

            // 4. Lock the slot into the appointments table up to staff capacity
            $appointment = $winner
                ? $this->bookSlot($client, $inquiry, $winner, $availableStaffCount)
                : null;
        }

        // 5. Queue the email to the client either way (confirmed, or slots unavailable)
        $this->notifyClient($client, $inquiry, $appointment);

        $serviceNames = Service::query()
            ->whereIn('id', $validated['services'])
            ->orderBy('service_name')
            ->pluck('service_name')
            ->all();

        return redirect()
            ->route('inquiry-form')
            ->with('inquiry_submitted', [
                'client_name' => $client->name,
                'client_email' => $client->email,
                'services' => $serviceNames,
                'scheduled' => $appointment !== null,
                'scheduled_date' => $appointment?->scheduled_date->format('l, F j, Y'),
                'scheduled_time' => $appointment?->formattedTimeRange(),
            ]);
    }

    protected function bookSlot($client, $inquiry, array $winner, int $availableStaffCount): ?Appointment
    {
        return DB::transaction(function () use ($client, $inquiry, $winner, $availableStaffCount) {
            $bookedCount = Appointment::whereIn('status', ['pending', 'ongoing'])
                ->whereDate('scheduled_date', $winner['date'])
                ->whereTime('start_time', $winner['startTime'])
                ->lockForUpdate()
                ->count();

            if ($bookedCount >= $availableStaffCount) {
                return null;
            }

            return Appointment::create([
                'client_id' => $client->id,
                'inquiry_id' => $inquiry->id,
                'user_id' => null, // Left unassigned for the admin
                'scheduled_date' => $winner['date'],
                'start_time' => $winner['startTime'],
                'end_time' => $winner['endTime'],
                'status' => 'pending',
            ]);
        });
    }

    protected function busySlots(int $availableStaffCount): array
    {
        $now = now();

        return Appointment::whereIn('status', ['pending', 'ongoing'])
            ->where(function ($query) use ($now): void {
                $query
                    ->whereDate('scheduled_date', '>', $now->toDateString())
                    ->orWhere(function ($todayQuery) use ($now): void {
                        $todayQuery
                            ->whereDate('scheduled_date', $now->toDateString())
                            ->where('end_time', '>=', $now->format('H:i:s'));
                    });
            })
            ->select('scheduled_date', 'start_time', 'end_time')
            ->groupBy('scheduled_date', 'start_time', 'end_time')
            ->havingRaw('COUNT(*) >= ?', [$availableStaffCount])
            ->get()
            ->map(function ($appt) {
                $date = Carbon::parse($appt->scheduled_date)->format('Y-m-d');
                $start = Carbon::parse($appt->start_time)->format('H:i');
                $end = Carbon::parse($appt->end_time)->format('H:i');

                return "{$date} {$start} - {$end}";
            })
            ->all();
    }

    /**
     * Upcoming confirmed appointment times, formatted "Y-m-d H:i".
     */

    /**
     * Ask Gemini to resolve the scheduling. The answer is verified in PHP:
     * it must be one of the client's two choices and must not be booked.
     */
    protected function evaluateSlotWithAI(array $choices, array $busySlots, string $period): ?array
    {
        $apiKey = config('services.gemini.key');

        if (! $apiKey || ! isset(self::SLOT_TIMES[$period])) {
            return null;
        }

        $startTime = self::SLOT_TIMES[$period]['start'];
        $endTime = self::SLOT_TIMES[$period]['end'];

        $firstDate = $choices[0]->format('Y-m-d');
        $secondDate = ($choices[1] ?? $choices[0])->format('Y-m-d');

        $option1 = "{$firstDate} {$startTime} - {$endTime}";
        $option2 = "{$secondDate} {$startTime} - {$endTime}";

        $prompt = "You are an automated scheduling assistant for a service business backend.
Client's Option 1: {$option1}
Client's Option 2: {$option2}

Already booked time slots (24-hour format YYYY-MM-DD HH:MM - HH:MM): ".json_encode($busySlots)."

Rules:
1. Check if Option 1 conflicts with any already booked time slot. If Option 1 is free, select Option 1.
2. If Option 1 conflicts, check Option 2. If Option 2 is free, select Option 2.
3. If both Option 1 and Option 2 conflict with booked slots, return status 'failed'.

Respond strictly in valid JSON matching this schema:
{
  \"status\": \"success\" or \"failed\",
  \"date\": \"YYYY-MM-DD\" or null,
  \"startTime\": \"HH:MM\" or null,
  \"endTime\": \"HH:MM\" or null
}";

        $model = config('services.gemini.model');

        try {
            $response = Http::withoutVerifying()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->timeout(15)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [
                        ['parts' => [['text' => $prompt]]],
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if ($response->failed()) {
                Log::error('Gemini scheduling request failed: '.$response->status().' - '.$response->body());

                return null;
            }

            $jsonText = $response->json('candidates.0.content.parts.0.text', '{}');
            $result = json_decode($jsonText, true);

            if (($result['status'] ?? '') !== 'success' || empty($result['date'])) {
                return null;
            }

            $pickedDate = Carbon::parse($result['date'])->format('Y-m-d');
            $pickedFullSlot = "{$pickedDate} {$startTime} - {$endTime}";
            $validDates = [$firstDate, $secondDate];

            if (in_array($pickedDate, $validDates, true) && ! in_array($pickedFullSlot, $busySlots, true)) {
                return [
                    'date' => $pickedDate,
                    'startTime' => Carbon::parse($startTime)->format('H:i:s'),
                    'endTime' => Carbon::parse($endTime)->format('H:i:s'),
                ];
            }
        } catch (\Throwable $e) {
            Log::error('AI Scheduling API Connection Error: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Plain-PHP fallback: choice 1 if free, otherwise choice 2.
     */
    protected function firstFreeChoice(array $choices, array $busySlots, string $period): ?array
    {
        if (! isset(self::SLOT_TIMES[$period])) {
            return null;
        }

        $startTime = self::SLOT_TIMES[$period]['start'];
        $endTime = self::SLOT_TIMES[$period]['end'];

        $freeChoice = collect($choices)->first(function (Carbon $choice) use ($busySlots, $startTime, $endTime) {
            $fullSlot = "{$choice->format('Y-m-d')} {$startTime} - {$endTime}";

            return ! in_array($fullSlot, $busySlots, true);
        });

        if (! $freeChoice) {
            return null;
        }

        return [
            'date' => $freeChoice->format('Y-m-d'),
            'startTime' => Carbon::parse($startTime)->format('H:i:s'),
            'endTime' => Carbon::parse($endTime)->format('H:i:s'),
        ];
    }

    /**
     * Log the notification and email the client.
     */
    protected function notifyClient(Client $client, Inquiry $inquiry, ?Appointment $appointment): void
    {
        $manageUrl = $inquiry->manageUrl($appointment);

        try {
            Mail::to($client->email)->queue(new BookingUpdateMail(
                client: $client,
                inquiry: $inquiry,
                appointment: $appointment,
                rescheduleUrl: $appointment ? null : $manageUrl,
                manageUrl: $manageUrl,
            ));

            if (app()->isLocal()) {
                Log::info("Client manage booking link (Inquiry #{$inquiry->id}): {$manageUrl}");
            }
        } catch (\Throwable $e) {
            Log::error('Booking email failed: '.$e->getMessage());
        }
    }

    // public function rescheduleForm( Inquiry $inquiry) {
    //        return view('inquiry.reschedule', ['inquiry' => $inquiry]);
    // }

    // public function reschedule(Request $request, Inquiry $inquiry)
    // {
    //     $client = $inquiry->client; // assumes Inquiry has a client() relationship

    //     // Already booked (e.g. they clicked the link twice)
    //     // if ($inquiry->status === 'confirmed') {
    //     //     return view('inquiry.reschedule-done', [
    //     //         'message' => 'This inquiry is already scheduled.',
    //     //     ]);
    //     // }

    //     if ($request->isMethod('get')) {
    //         return view('inquiry.reschedule', [
    //             'inquiry'        => $inquiry,
    //             'availableSlots' => $this->availableSlots(),
    //         ]);
    //     }

    //     $validated = $request->validate([
    //         'first_date'     => 'required|date|after:today',
    //         'second_date'    => 'required|date|after:today|different:first_date',
    //         'preferred_time' => 'required|in:morning,afternoon,anytime',
    //     ]);

    //     $period = $validated['preferred_time'] === 'anytime'
    //         ? collect(array_keys(self::SLOT_TIMES))->shuffle()->first()
    //         : $validated['preferred_time'];

    //     $choices = [
    //         Carbon::parse($validated['first_date'])->setTimeFromTimeString(self::SLOT_TIMES[$period]),
    //         Carbon::parse($validated['second_date'])->setTimeFromTimeString(self::SLOT_TIMES[$period]),
    //     ];

    //     $inquiry->update([
    //         'first_date_time_choice'  => $choices[0],
    //         'second_date_time_choice' => $choices[1],
    //     ]);

    //     $busySlots   = $this->busySlots();
    //     $winner      = $this->firstFreeChoice($choices, $busySlots);
    // $appointment = $winner ? $this->bookSlot($client, $inquiry, $winner) : null;

    //     $this->notifyClient($client, $inquiry, $appointment); // sends a fresh link if still unavailable

    //     // if ($appointment) {
    //     //     return view('inquiry.reschedule-done', [
    //     //         'message' => 'Scheduled for ' . $appointment->scheduled_date_time->format('F j, Y \a\t g:i A') . '. A confirmation email is on its way.',
    //     //     ]);
    //     // }

    //     return redirect('inquire-form');
    // }

    // protected function availableSlots(int $count = 5, ?Carbon $from = null): array
    // {
    //     $busy  = $this->busySlots();
    //     $day   = CarbonImmutable::parse($from ?? now()->addDay())->startOfDay();
    //     $limit = $day->addDays(30);
    //     $slots = [];

    //     while (count($slots) < $count && $day->lte($limit)) {
    //         if (! $day->isSunday()) {
    //             foreach (self::SLOT_TIMES as $period => $time) {
    //                 $slot = $day->setTimeFromTimeString($time); // new object

    //                 if (! in_array($slot->format(self::SLOT_FORMAT), $busy)) {
    //                     $slots[] = ['period' => $period, 'datetime' => $slot];

    //                     if (count($slots) === $count) {
    //                         break;
    //                     }
    //                 }
    //             }
    //         }

    //         $day = $day->addDay(); // note: reassign, it doesn't change $day itself
    //     }

    //     return $slots;
    // }
}
