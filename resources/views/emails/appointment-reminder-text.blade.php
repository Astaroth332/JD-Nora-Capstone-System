Hello {{ $appointment->client?->name ?? 'Valued Client' }},

This is a friendly 24-hour reminder about your upcoming appointment with {{ config('app.name') }}.

Date: {{ $appointment->scheduled_date->format('l, F j, Y') }}
Time: {{ $appointment->formattedTimeRange() }}
@if ($appointment->clientVisibleStaffName())
Assigned Technician: {{ $appointment->clientVisibleStaffName() }}
@endif
@if ($appointment->inquiry && $appointment->inquiry->services->isNotEmpty())
Services: {{ $appointment->inquiry->services->pluck('service_name')->join(', ') }}
@endif

View your appointment reminder details:
{!! $reminderUrl !!}

Online editing, rescheduling, and cancellation close 24 hours before your scheduled appointment.
For urgent changes, please call +63 912 345 6789 or email jdnorabuilder@gmail.com.

We look forward to seeing you,
{{ config('app.name') }}
