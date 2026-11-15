<div style="font-family: Arial, sans-serif; max-width: 560px; margin: 0 auto; color: #222;">
    <h2 style="margin-bottom: 4px;">Hello {{ $client->name }},</h2>

    @if ($appointment)
        <p>Your appointment has been <strong>confirmed</strong>.</p>

        <p>
            <strong>Date &amp; time:</strong>
            {{ $appointment->scheduled_date_time->format('F j, Y \a\t g:i A') }}
        </p>
    @else
        <p>
            Thank you for your inquiry. Unfortunately, both of your preferred time slots
            are already booked. Please submit a new inquiry with alternative dates, or reply
            to this email and we will help you find a time.
        </p>
    @endif

    <p>
        <strong>Services requested:</strong>
        {{ $inquiry->services->pluck('service_name')->join(', ') }}
    </p>

    @if ($appointment)
        <p>If you need to change your schedule, please reply to this email.</p>
    @endif

    <p>Thank you,<br>{{ config('app.name') }}</p>
</div>