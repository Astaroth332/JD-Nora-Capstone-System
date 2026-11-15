<?php

namespace App\Http\Controllers;
use App\Mail\BookingUpdateMail;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Notification;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;


class InquiryController extends Controller
{
      private const SLOT_FORMAT = 'Y-m-d H:i';
    public function create()
    {
        
    $services = Service::orderBy('service_name')->get();
        return view("inquiry.create", [
            'services' => $services
        ]);
    }

    public function store(Request $request) {

    
    $validated = $request->validate([
    'name' => 'required|string|max:255',
    'email' => 'required|email|max:255',
    'phone' => 'required|string|max:50',
    'address' => 'required|string|max:500',
    'services' => 'required|array|min:1',
    'services.*' => 'exists:services,id',
    'first_date_time_choice' => 'required|date|after:now',
    'second_date_time_choice' => 'required|date|after:now|different:first_date_time_choice',
    'job_description' => 'required|string',
],[
    'services.required' => 'Please select at least one service.',
    'services.min' => 'Please select at least one service.',
]);



  $choices = [
            Carbon::parse($validated['first_date_time_choice']),
            Carbon::parse($validated['second_date_time_choice']),
        ];

         [$client, $inquiry] = DB::transaction(function () use ($validated, $choices) {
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
                'first_date_time_choice' => $choices[0],
                'second_date_time_choice' => $choices[1],
                'job_description' => $validated['job_description'] ?? 'Service booking request via web form.',
                'status' => 'new',
            ]);

            $inquiry->services()->attach($validated['services']);

            return [$client, $inquiry];
        });


        // 3. Ask Gemini AI to pick the slot. This runs OUTSIDE the transaction
        //    so a slow API call never keeps the database locked.
        $busySlots = $this->busySlots();

        // If the AI fails or returns something invalid, fall back to the same
        // rule in plain PHP so the client is never left without an answer.
        $winner = $this->evaluateSlotWithAI($choices, $busySlots)
            ?? $this->firstFreeChoice($choices, $busySlots);

        // 4. Lock the slot into the appointments table
        $appointment = $winner ? $this->bookSlot($client, $inquiry, $winner) : null;

        if (! $appointment) {
            $inquiry->update(['status' => 'contacted']);
        }

        // 5. Email the client either way (confirmed, or slots unavailable)
        $this->notifyClient($client, $inquiry, $appointment);

        if (! $appointment) {
            return back()
                ->withInput()
                ->withErrors(['msg' => 'Both of your preferred time slots are fully booked. Please choose alternative dates.']);
        }

        $readable = $appointment->scheduled_date_time->format('F j, Y \a\t g:i A');

        return redirect()->back()->with('success', "Success! Your appointment has been scheduled for {$readable}. A confirmation email was sent to {$client->email}.");
    }

    /**
     * Upcoming confirmed appointment times, formatted "Y-m-d H:i".
     */
    protected function busySlots(): array
    {
        return Appointment::where('status', 'confirmed')
            ->where('scheduled_date_time', '>=', now())
            ->pluck('scheduled_date_time')
            ->map(fn ($date) => Carbon::parse($date)->format(self::SLOT_FORMAT))
            ->all();
    }

    /**
     * Ask Gemini to resolve the scheduling. The answer is verified in PHP:
     * it must be one of the client's two choices and must not be booked.
     */
    protected function evaluateSlotWithAI(array $choices, array $busySlots): ?Carbon
    {
        $apiKey = config('services.gemini.key');

        if (! $apiKey) {
            return null;
        }

        $option1 = $choices[0]->format(self::SLOT_FORMAT);
        $option2 = $choices[1]->format(self::SLOT_FORMAT);

        $prompt = "You are an automated scheduling assistant for a service business backend.
Client's Option 1: {$option1}
Client's Option 2: {$option2}

Already booked time slots (Format YYYY-MM-DD HH:MM): " . json_encode($busySlots) . "

Rules:
1. Check if Option 1 conflicts with any already booked time slot. If Option 1 is free, select Option 1.
2. If Option 1 conflicts, check Option 2. If Option 2 is free, select Option 2.
3. If both Option 1 and Option 2 conflict with booked slots, return status 'failed'.

Respond strictly in valid JSON matching this schema:
{
  \"status\": \"success\" or \"failed\",
  \"scheduled_at\": \"YYYY-MM-DD HH:MM:SS\" or null
}";
$model = config('services.gemini.model');


        try {
            $response = Http::withoutVerifying()
                ->withHeaders(['x-goog-api-key' => $apiKey]) // key in header, not in the URL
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
                Log::error('Gemini scheduling request failed: ' . $response->status() . ' - ' . $response->body());

                return null;
            }

            $jsonText = $response->json('candidates.0.content.parts.0.text', '{}');
            $result = json_decode($jsonText, true);

            if (($result['status'] ?? '') !== 'success' || empty($result['scheduled_at'])) {
                return null;
            }

            $picked = Carbon::parse($result['scheduled_at'])->format(self::SLOT_FORMAT);

            // Safety check: the AI's answer must be one of the two choices and still free
            foreach ($choices as $choice) {
                if ($choice->format(self::SLOT_FORMAT) === $picked && ! in_array($picked, $busySlots)) {
                    return $choice;
                }
            }
        } catch (\Throwable $e) {
            Log::error('AI Scheduling API Connection Error: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Plain-PHP fallback: choice 1 if free, otherwise choice 2.
     */
    protected function firstFreeChoice(array $choices, array $busySlots): ?Carbon
    {
        return collect($choices)->first(
            fn (Carbon $choice) => ! in_array($choice->format(self::SLOT_FORMAT), $busySlots)
        );
    }

    /**
     * Create the appointment, re-checking the slot under a lock so two
     * simultaneous requests cannot book the same time.
     */
    protected function bookSlot(Client $client, Inquiry $inquiry, Carbon $slot): ?Appointment
    {
        return DB::transaction(function () use ($client, $inquiry, $slot) {
            $taken = Appointment::where('status', 'confirmed')
                ->where('scheduled_date_time', $slot)
                ->lockForUpdate()
                ->exists();

            if ($taken) {
                return null;
            }

            $appointment = Appointment::create([
                'client_id' => $client->id,
                'inquiry_id' => $inquiry->id,
                'scheduled_date_time' => $slot,
                'status' => 'confirmed',
            ]);

            $inquiry->update(['status' => 'quoted']);

            return $appointment;
        });
    }

    /**
     * Log the notification and email the client.
     */
    protected function notifyClient(Client $client, Inquiry $inquiry, ?Appointment $appointment): void
    {
        $subject = $appointment
            ? 'Appointment Confirmed & Scheduled'
            : 'Inquiry Received - Preferred Time Slots Unavailable';

        $body = $appointment
            ? "Hello {$client->name}, your appointment has been scheduled for "
                . $appointment->scheduled_date_time->format('F j, Y \a\t g:i A') . '.'
            : "Hello {$client->name}, we received your inquiry but both preferred time slots are fully booked.";

        // $notification = Notification::create([
        //     'client_id' => $client->id,
        //     'channel' => 'email',
        //     'subject' => $subject,
        //     'body' => $body,
        //     'status' => 'pending',
        // ]);

        try {
            Mail::to($client->email)->send(new BookingUpdateMail($client, $inquiry, $appointment));
            // $notification->update(['status' => 'sent']);
        } catch (\Throwable $e) {
            Log::error('Booking email failed: ' . $e->getMessage());
            // $notification->update(['status' => 'failed']);
        }

       
    }
}
