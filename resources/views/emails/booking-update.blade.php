<div style="font-family: Arial, sans-serif; max-width: 560px; margin: 0 auto; color: #222; line-height: 1.6;">
    <h2 style="margin-bottom: 8px;">Hello {{ $client->name }},</h2>

    @if ($appointment)
        <p>Your appointment with <strong>{{ config('app.name') }}</strong> has been scheduled.</p>

        <p style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 12px 16px;">
            <strong>Date:</strong> {{ $appointment->scheduled_date->format('l, F j, Y') }}<br>
            <strong>Time:</strong> {{ $appointment->formattedTimeRange() }}
        </p>
    @else
        <p>We received your inquiry, but your preferred date slots were fully booked at the moment.</p>
    @endif

    <p>
        <strong>Services requested:</strong>
        {{ $inquiry->services->pluck('service_name')->join(', ') }}
    </p>

    @if ($manageUrl)
        <p style="margin: 20px 0;">
            <a
                href="{{ $manageUrl }}"
                style="display: inline-block; background: #FFE000; color: #111; font-weight: bold; text-decoration: none; padding: 12px 20px; border-radius: 8px;"
            >
                {{ $appointment ? 'Manage, Reschedule, or Cancel Booking' : 'Choose an Available Schedule' }}
            </a>
        </p>
        <p style="font-size: 13px; color: #555;">
            Online editing, rescheduling, and cancellation close 24 hours before your scheduled appointment.
        </p>
    @endif

    <p style="margin-top: 24px;">Thank you,<br><strong>{{ config('app.name') }}</strong></p>
</div>
