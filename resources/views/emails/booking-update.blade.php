<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #18181b; line-height: 1.6;">
    <div style="border-top: 4px solid #FFE000; padding-top: 16px;">
        <h2 style="margin: 0 0 8px 0; color: #09090b;">Hello {{ $client->name }},</h2>

        @if (filled($summaryText))
            <p style="margin: 0 0 16px 0; color: #3f3f46;">{{ $summaryText }}</p>
        @elseif ($confirmedAppointments->isNotEmpty() && $unassignedAppointments->isNotEmpty())
            <p style="margin: 0 0 16px 0; color: #3f3f46;">
                We have reserved part of your requested visit with <strong>{{ config('app.name') }}</strong>. Please pick an open date for the remaining service(s) below.
            </p>
        @elseif ($confirmedAppointments->isNotEmpty())
            <p style="margin: 0 0 16px 0; color: #3f3f46;">
                Your appointment schedule with <strong>{{ config('app.name') }}</strong> has been confirmed.
            </p>
        @else
            <p style="margin: 0 0 16px 0; color: #3f3f46;">
                We received your inquiry, and our specialists were fully booked on your preferred dates. Please select an open schedule below.
            </p>
        @endif
    </div>

    @if ($confirmedAppointments->isNotEmpty())
        <div style="margin: 18px 0;">
            <p style="margin: 0 0 10px 0; font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.05em; color: #09090b;">
                Confirmed Visits
            </p>

            @foreach ($confirmedAppointments as $visit)
                @php($visitServices = $visit->services->isNotEmpty() ? $visit->services : $inquiry->services)
                <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 12px 16px; margin-bottom: 10px;">
                    <div style="font-weight: bold; color: #09090b;">
                        {{ $visit->scheduled_date?->format('l, F j, Y') }}
                    </div>
                    <div style="font-size: 14px; color: #27272a;">
                        <strong>Arrival Window:</strong> {{ $visit->formattedTimeRange() }}
                    </div>
                    <div style="font-size: 14px; color: #27272a;">
                        <strong>Services Covered:</strong> {{ $visitServices->pluck('service_name')->join(', ') ?: 'General Inspection' }}
                    </div>
                    @if ($visit->clientVisibleStaffName())
                        <div style="font-size: 14px; color: #27272a;">
                            <strong>Assigned Technician:</strong> {{ $visit->clientVisibleStaffName() }}
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($unassignedAppointments->isNotEmpty())
        <div style="margin: 18px 0; background: #fff7ed; border: 1px solid #fdba74; border-radius: 10px; padding: 14px 16px;">
            <p style="margin: 0 0 6px 0; font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.05em; color: #9a3412;">
                Action Required — Choose an Available Date
            </p>
            <p style="margin: 0 0 8px 0; font-size: 14px; color: #7c2d12;">
                No qualified specialist was available on your 1st or 2nd choice dates for the service(s) below. Please choose an open date using your management link:
            </p>
            <ul style="margin: 0; padding-left: 18px; font-size: 14px; color: #7c2d12;">
                @foreach ($unassignedAppointments as $pendingVisit)
                    @php($pendingServices = $pendingVisit->services->isNotEmpty() ? $pendingVisit->services : $inquiry->services)
                    <li style="margin-bottom: 4px;">
                        <strong>{{ $pendingServices->pluck('service_name')->join(', ') ?: 'Requested Service' }}</strong>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (! empty($singleVisitSuggestions))
        <div style="margin: 18px 0; background: #fefce8; border: 1px solid #facc15; border-radius: 10px; padding: 14px 16px;">
            <p style="margin: 0 0 6px 0; font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.05em; color: #09090b;">
                {{ $isMultiServiceSuggestion ? 'Prefer 1 Appointment Instead?' : 'Next Available Dates' }}
            </p>
            <p style="margin: 0 0 10px 0; font-size: 13px; color: #3f3f46;">
                {{ $singleVisitReason ?: ($isMultiServiceSuggestion ? 'Want all selected services inspected in 1 visit? These upcoming open arrival windows can accommodate everything together:' : 'Your preferred arrival window is already at capacity. Here are the next open dates available for your visit:') }}
            </p>
            <ul style="margin: 0 0 8px 0; padding-left: 18px; font-size: 13px; color: #18181b;">
                @foreach ($singleVisitSuggestions as $slot)
                    <li style="margin-bottom: 4px;">
                        <strong>{{ $slot['formatted_date'] }}</strong> &bull; {{ $slot['label'] }}
                    </li>
                @endforeach
            </ul>
            <p style="margin: 0; font-size: 12px; color: #52525b;">
                @if ($isMultiServiceSuggestion)
                    Use the <strong>Manage Bookings &amp; Choose Date</strong> button below if you would like to switch to one of these dates.
                @else
                    Use the <strong>Manage Bookings &amp; Choose Date</strong> button below to pick one of these open dates.
                @endif
            </p>
        </div>
    @endif

    @if (filled($inquiry->city))
        <p style="font-size: 14px; color: #3f3f46; margin: 12px 0;">
            <strong>Service City / Municipality:</strong> {{ $inquiry->city }}
        </p>
    @endif

    <p style="font-size: 14px; color: #3f3f46; margin: 0 0 16px 0;">
        <strong>All Services Requested:</strong>
        {{ $inquiry->services->pluck('service_name')->join(', ') ?: 'General Inquiry' }}
    </p>

    @if ($manageUrl)
        <p style="margin: 22px 0;">
            <a
                href="{{ $manageUrl }}"
                style="display: inline-block; background: #FFE000; color: #09090b; font-weight: bold; text-decoration: none; padding: 12px 22px; border-radius: 8px;"
            >
                {{ $unassignedAppointments->isNotEmpty() ? 'Manage Bookings & Choose Date' : 'Manage, Reschedule, or Cancel Booking' }}
            </a>
        </p>
        <p style="font-size: 13px; color: #52525b;">
            Online editing, rescheduling, and cancellation for scheduled visits close 24 hours before the scheduled appointment.
        </p>
    @endif

    <p style="margin-top: 24px;">Thank you,<br><strong>{{ config('app.name') }}</strong></p>
</div>
