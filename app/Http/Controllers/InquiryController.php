<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use App\Services\BookingCommitService;
use App\Services\BookingNotificationService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class InquiryController extends Controller
{
    public function create(): View
    {
        $services = Service::query()
            ->where('is_active', true)
            ->orderBy('service_name')
            ->get();

        return view('inquiry.create', [
            'services' => $services,
        ]);
    }

    public function store(
        Request $request,
        BookingCommitService $bookingCommitService,
        BookingNotificationService $notificationService,
    ): RedirectResponse {
        $notSunday = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            try {
                if (CarbonImmutable::parse($value)->isSunday()) {
                    $fail(__('We are closed on Sundays. Please select a date from Monday to Saturday.'));
                }
            } catch (Throwable) {
                // Handled by the date validation rule.
            }
        };

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|string|max:50',
            'address' => 'required|string|max:500',
            'city' => 'nullable|string|max:120',
            'services' => 'required|array|min:1',
            'services.*' => 'exists:services,id',
            'first_date' => ['required', 'date', 'after:today', $notSunday],
            'second_date' => ['nullable', 'date', 'after:today', 'different:first_date', $notSunday],
            'preferred_time' => 'required|in:morning,afternoon,anytime',
            'job_description' => 'required|string',
        ], [
            'services.required' => 'Please select at least one service.',
            'services.min' => 'Please select at least one service.',
        ]);

        $city = trim((string) ($validated['city'] ?? ''));
        $preference = $validated['preferred_time'];
        $periods = $preference === 'anytime'
            ? array_keys(Appointment::SLOT_TIMES)
            : [$preference];

        $firstDate = CarbonImmutable::parse($validated['first_date'])->toDateString();
        $secondDate = filled($validated['second_date'] ?? null)
            ? CarbonImmutable::parse($validated['second_date'])->toDateString()
            : null;

        $preferredSlots = [];

        foreach ($periods as $period) {
            $preferredSlots[] = [
                'choice' => 1,
                'date' => $firstDate,
                'period' => $period,
            ];
        }

        if ($secondDate !== null) {
            foreach ($periods as $period) {
                $preferredSlots[] = [
                    'choice' => 2,
                    'date' => $secondDate,
                    'period' => $period,
                ];
            }
        }

        [$client, $inquiry] = DB::transaction(function () use ($validated, $city, $firstDate, $secondDate, $preference): array {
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
                'city' => $city !== '' ? $city : null,
                'first_date_choice' => $firstDate,
                'second_date_choice' => $secondDate,
                'preferred_time' => $preference,
                'job_description' => $validated['job_description'],
                'status' => 'pending',
            ]);

            $inquiry->services()->attach($validated['services']);

            return [$client, $inquiry];
        });

        $result = $bookingCommitService->bookInquiry(
            inquiry: $inquiry,
            serviceIds: $validated['services'],
            city: $city,
            preferredSlots: $preferredSlots,
            bookingNotes: $validated['job_description'],
        );

        $notificationService->notifyNewBooking($inquiry, $result['appointments'], $result['email_summary']);

        $firstScheduled = $result['appointments']->first(
            fn (Appointment $appointment): bool => $appointment->status !== 'unassigned' && $appointment->scheduled_date !== null
        );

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
                'scheduled' => $firstScheduled !== null,
                'scheduled_date' => $firstScheduled?->scheduled_date?->format('l, F j, Y'),
                'scheduled_time' => $firstScheduled?->formattedTimeRange(),
            ]);
    }
}
