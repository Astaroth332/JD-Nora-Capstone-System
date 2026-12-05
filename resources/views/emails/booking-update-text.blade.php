Hello {{ $client->name }},

@if (filled($summaryText))
{{ $summaryText }}
@elseif ($confirmedAppointments->isNotEmpty() && $unassignedAppointments->isNotEmpty())
We have reserved part of your requested visit with {{ config('app.name') }}. Please pick an open date for the remaining service(s) below.
@elseif ($confirmedAppointments->isNotEmpty())
Your appointment schedule with {{ config('app.name') }} has been confirmed.
@else
We received your inquiry, and our specialists were fully booked on your preferred dates. Please select an open schedule below.
@endif

@if ($confirmedAppointments->isNotEmpty())
CONFIRMED VISITS:
@foreach ($confirmedAppointments as $visit)
@php($visitServices = $visit->services->isNotEmpty() ? $visit->services : $inquiry->services)
- Date: {!! $visit->scheduled_date?->format('l, F j, Y') !!}
  Arrival Window: {!! $visit->formattedTimeRange() !!}
  Services Covered: {!! $visitServices->pluck('service_name')->join(', ') ?: 'General Inspection' !!}
@if ($visit->clientVisibleStaffName())
  Assigned Technician: {!! $visit->clientVisibleStaffName() !!}
@endif
@endforeach

@endif
@if ($unassignedAppointments->isNotEmpty())
ACTION REQUIRED (CHOOSE AN AVAILABLE DATE):
No qualified specialist was available on your 1st or 2nd choice dates for:
@foreach ($unassignedAppointments as $pendingVisit)
@php($pendingServices = $pendingVisit->services->isNotEmpty() ? $pendingVisit->services : $inquiry->services)
- {!! $pendingServices->pluck('service_name')->join(', ') ?: 'Requested Service' !!}
@endforeach

@endif
@if (! empty($singleVisitSuggestions))
{!! $isMultiServiceSuggestion ? 'PREFER 1 APPOINTMENT INSTEAD?' : 'NEXT AVAILABLE DATES:' !!}
{!! $singleVisitReason ?: ($isMultiServiceSuggestion ? 'Want all selected services inspected in 1 visit? These upcoming open arrival windows can accommodate everything together:' : 'Your preferred arrival window is already at capacity. Here are the next open dates available for your visit:') !!}
@foreach ($singleVisitSuggestions as $slot)
- {!! $slot['formatted_date'] !!} | {!! $slot['label'] !!}
@endforeach
{!! $isMultiServiceSuggestion ? 'Use the link below to reschedule to one of these open slots if you prefer a single visit.' : 'Use the link below to pick one of these open dates for your visit.' !!}

@endif
@if (filled($inquiry->city))
Service City / Municipality: {!! $inquiry->city !!}
@endif
All Services Requested: {!! $inquiry->services->pluck('service_name')->join(', ') ?: 'General Inquiry' !!}

@if ($manageUrl)
{!! $unassignedAppointments->isNotEmpty() ? 'Manage Bookings & Choose Date:' : 'Manage, Reschedule, or Cancel Booking:' !!}
{!! $manageUrl !!}

Online editing, rescheduling, and cancellation for scheduled visits close 24 hours before the scheduled appointment.
@endif

Thank you,
{{ config('app.name') }}
