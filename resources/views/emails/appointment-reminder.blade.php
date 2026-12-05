<div style="font-family: Arial, sans-serif; max-width: 560px; margin: 0 auto; color: #222; line-height: 1.6;">
    <h2 style="margin-bottom: 8px;">Hello {{ $appointment->client?->name ?? 'Valued Client' }},</h2>

    <p>
        This is a friendly <strong>24-hour reminder</strong> about your upcoming appointment with
        <strong>{{ config('app.name') }}</strong>.
    </p>

    <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 14px 16px; margin: 16px 0;">
        <strong>Date:</strong> {{ $appointment->scheduled_date->format('l, F j, Y') }}<br>
        <strong>Time:</strong> {{ $appointment->formattedTimeRange() }}<br>
        @if ($appointment->clientVisibleStaffName())
            <strong>Assigned Technician:</strong> {{ $appointment->clientVisibleStaffName() }}<br>
        @endif
        @if ($appointment->inquiry && $appointment->inquiry->services->isNotEmpty())
            <strong>Services:</strong> {{ $appointment->inquiry->services->pluck('service_name')->join(', ') }}
        @endif
    </div>

    <p style="margin: 20px 0;">
        <a
            href="{{ $reminderUrl }}"
            style="display: inline-block; background: #FFE000; color: #111; font-weight: bold; text-decoration: none; padding: 12px 20px; border-radius: 8px;"
        >
            View Appointment Reminder Details
        </a>
    </p>

    <p style="font-size: 13px; color: #555;">
        Online editing, rescheduling, and cancellation close 24 hours before your scheduled appointment.
        For urgent changes, please call us at <strong>+63 912 345 6789</strong> or email <strong>jdnorabuilder@gmail.com</strong>.
    </p>

    <p style="margin-top: 24px;">We look forward to seeing you,<br><strong>{{ config('app.name') }}</strong></p>
</div>
