Hello {{ $client->name }},

@if ($appointment)
Your appointment with {{ config('app.name') }} has been scheduled.

Date: {{ $appointment->scheduled_date->format('l, F j, Y') }}
Time: {{ $appointment->formattedTimeRange() }}
@else
We received your inquiry, but your preferred date slots were fully booked at the moment.
@endif

Services requested: {{ $inquiry->services->pluck('service_name')->join(', ') }}

@if ($manageUrl)
{{ $appointment ? 'Manage, reschedule, or cancel your booking:' : 'Choose an available schedule:' }}
{!! $manageUrl !!}

Online editing, rescheduling, and cancellation close 24 hours before your scheduled appointment.
@endif

Thank you,
{{ config('app.name') }}
