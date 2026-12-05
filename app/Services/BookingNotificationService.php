<?php

namespace App\Services;

use App\Mail\BookingUpdateMail;
use App\Models\Appointment;
use App\Models\Inquiry;
use App\Models\InquiryNote;
use App\Models\User;
use App\Notifications\BookingActivityNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

class BookingNotificationService
{
    public function __construct(
        public AppointmentAvailabilityService $availabilityService,
    ) {}

    /**
     * Fetch all active admin users who should receive dispatcher notifications.
     *
     * @return EloquentCollection<int, User>
     */
    public function activeAdmins(): EloquentCollection
    {
        return User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->get();
    }

    /**
     * Send the combined confirmation email to the client and notify Admins and assigned Staff.
     *
     * @param  Collection<int, Appointment>  $appointments
     */
    public function notifyNewBooking(Inquiry $inquiry, Collection $appointments, string $emailSummary): void
    {
        $inquiry->loadMissing(['client', 'services']);

        $firstScheduled = $appointments->first(
            fn (Appointment $appointment): bool => $appointment->status !== 'unassigned' && $appointment->scheduled_date !== null
        );

        $scheduledCount = $appointments->where('status', '!=', 'unassigned')->count();
        $unassignedCount = $appointments->where('status', 'unassigned')->count();

        [$singleVisitSuggestions, $singleVisitReason] = $this->buildSingleVisitEmailSuggestion(
            inquiry: $inquiry,
            appointments: $appointments,
            scheduledCount: $scheduledCount,
            unassignedCount: $unassignedCount,
        );

        $manageUrl = $inquiry->manageUrl($firstScheduled);

        if ($inquiry->client !== null && filled($inquiry->client->email)) {
            $this->queueClientMail(new BookingUpdateMail(
                client: $inquiry->client,
                inquiry: $inquiry,
                appointment: $firstScheduled,
                rescheduleUrl: $firstScheduled ? null : $manageUrl,
                manageUrl: $manageUrl,
                emailSummary: $emailSummary,
                singleVisitSuggestions: $singleVisitSuggestions,
                singleVisitReason: $singleVisitReason,
            ), $inquiry->id, $manageUrl);
        }

        $clientName = $inquiry->client?->name ?? __('A client');
        $serviceList = $inquiry->services->pluck('service_name')->join(', ') ?: __('requested services');

        $adminMessage = $unassignedCount > 0
            ? __(':client submitted Inquiry #:id (:services). :scheduled visit(s) scheduled and :unassigned awaiting schedule.', [
                'client' => $clientName,
                'id' => $inquiry->id,
                'services' => $serviceList,
                'scheduled' => $scheduledCount,
                'unassigned' => $unassignedCount,
            ])
            : __(':client submitted Inquiry #:id (:services) with :scheduled confirmed visit(s).', [
                'client' => $clientName,
                'id' => $inquiry->id,
                'services' => $serviceList,
                'scheduled' => $scheduledCount,
            ]);

        $this->notifyUsers(
            $this->activeAdmins(),
            new BookingActivityNotification(
                title: __('New Booking Submitted'),
                message: $adminMessage,
                eventType: 'new_booking',
                inquiryId: $inquiry->id,
                appointmentId: $firstScheduled?->id,
                actionUrl: route('appointments'),
                meta: [
                    'scheduled_count' => $scheduledCount,
                    'unassigned_count' => $unassignedCount,
                ],
            ),
        );

        foreach ($appointments as $appointment) {
            if ($appointment->user_id === null || $appointment->status === 'unassigned') {
                continue;
            }

            $staff = $appointment->assignedStaff ?? User::query()->find($appointment->user_id);

            if ($staff === null || ! $staff->is_active) {
                continue;
            }

            $visitServices = $appointment->services->pluck('service_name')->join(', ') ?: $serviceList;
            $dateText = $appointment->scheduled_date?->format('M j, Y') ?? __('Pending');

            $staff->notify(new BookingActivityNotification(
                title: __('New Site Visit Assigned'),
                message: __('You have been assigned to :client for :services on :date (:window).', [
                    'client' => $clientName,
                    'services' => $visitServices,
                    'date' => $dateText,
                    'window' => $appointment->formattedTimeRange(),
                ]),
                eventType: 'staff_assigned',
                inquiryId: $inquiry->id,
                appointmentId: $appointment->id,
                actionUrl: route('tasks'),
            ));
        }
    }

    /**
     * Notify client, assigned staff, and admins when the client chooses a date for an unassigned card.
     */
    public function notifyClientPickedDate(Appointment $appointment): void
    {
        $appointment->loadMissing(['client', 'inquiry.services', 'services', 'assignedStaff']);
        $inquiry = $appointment->inquiry;

        if ($inquiry === null) {
            return;
        }

        $serviceList = $this->appointmentServiceLabel($appointment);
        $summary = __('Thank you for selecting a schedule for :services. Your visit is now reserved for :date (:window).', [
            'services' => $serviceList,
            'date' => $appointment->scheduled_date?->format('l, F j, Y') ?? '',
            'window' => $appointment->formattedTimeRange(),
        ]);

        if ($inquiry->client !== null && filled($inquiry->client->email)) {
            $manageUrl = $inquiry->manageUrl($appointment);

            $this->queueClientMail(new BookingUpdateMail(
                client: $inquiry->client,
                inquiry: $inquiry,
                appointment: $appointment,
                manageUrl: $manageUrl,
                emailSummary: $summary,
            ), $inquiry->id, $manageUrl);
        }

        $clientName = $inquiry->client?->name ?? __('Client');

        $recipients = $this->mergeRecipients($this->activeAdmins(), $appointment->assignedStaff);

        $this->notifyUsers(
            $recipients,
            new BookingActivityNotification(
                title: __('Client Selected Visit Schedule'),
                message: __(':client chose :date (:window) for :services.', [
                    'client' => $clientName,
                    'date' => $appointment->scheduled_date?->format('M j, Y') ?? '',
                    'window' => $appointment->formattedTimeRange(),
                    'services' => $serviceList,
                ]),
                eventType: 'client_selected_date',
                inquiryId: $inquiry->id,
                appointmentId: $appointment->id,
                actionUrl: route('appointments'),
            ),
        );
    }

    /**
     * Notify client, assigned/previous staff, and admins when the client reschedules a visit.
     */
    public function notifyClientRescheduled(Appointment $appointment, ?User $previousStaff = null): void
    {
        $appointment->loadMissing(['client', 'inquiry.services', 'services', 'assignedStaff']);
        $inquiry = $appointment->inquiry;

        if ($inquiry === null) {
            return;
        }

        $serviceList = $this->appointmentServiceLabel($appointment);
        $summary = __('Your appointment for :services has been rescheduled to :date (:window).', [
            'services' => $serviceList,
            'date' => $appointment->scheduled_date?->format('l, F j, Y') ?? '',
            'window' => $appointment->formattedTimeRange(),
        ]);

        if ($inquiry->client !== null && filled($inquiry->client->email)) {
            $manageUrl = $inquiry->manageUrl($appointment);

            $this->queueClientMail(new BookingUpdateMail(
                client: $inquiry->client,
                inquiry: $inquiry,
                appointment: $appointment,
                manageUrl: $manageUrl,
                emailSummary: $summary,
            ), $inquiry->id, $manageUrl);
        }

        $clientName = $inquiry->client?->name ?? __('Client');
        $recipients = $this->mergeRecipients($this->activeAdmins(), $appointment->assignedStaff, $previousStaff);

        $this->notifyUsers(
            $recipients,
            new BookingActivityNotification(
                title: __('Appointment Rescheduled by Client'),
                message: __(':client rescheduled :services to :date (:window).', [
                    'client' => $clientName,
                    'services' => $serviceList,
                    'date' => $appointment->scheduled_date?->format('M j, Y') ?? '',
                    'window' => $appointment->formattedTimeRange(),
                ]),
                eventType: 'client_rescheduled',
                inquiryId: $inquiry->id,
                appointmentId: $appointment->id,
                actionUrl: route('appointments'),
            ),
        );
    }

    /**
     * Notify client, previously assigned staff, and admins when a client cancels a visit.
     */
    public function notifyClientCancelled(Appointment $appointment, ?User $previousStaff = null): void
    {
        $appointment->loadMissing(['client', 'inquiry.services', 'services', 'assignedStaff']);
        $inquiry = $appointment->inquiry;

        if ($inquiry === null) {
            return;
        }

        $serviceList = $this->appointmentServiceLabel($appointment);
        $summary = __('Your visit for :services has been cancelled as requested.', [
            'services' => $serviceList,
        ]);

        if ($inquiry->client !== null && filled($inquiry->client->email)) {
            $manageUrl = $inquiry->manageUrl();

            $this->queueClientMail(new BookingUpdateMail(
                client: $inquiry->client,
                inquiry: $inquiry,
                appointment: null,
                manageUrl: $manageUrl,
                emailSummary: $summary,
                subjectLine: __('Booking Update — Appointment Cancelled'),
            ), $inquiry->id, $manageUrl);
        }

        $clientName = $inquiry->client?->name ?? __('Client');
        $recipients = $this->mergeRecipients($this->activeAdmins(), $appointment->assignedStaff, $previousStaff);

        $this->notifyUsers(
            $recipients,
            new BookingActivityNotification(
                title: __('Appointment Cancelled by Client'),
                message: __(':client cancelled the visit for :services.', [
                    'client' => $clientName,
                    'services' => $serviceList,
                ]),
                eventType: 'client_cancelled',
                inquiryId: $inquiry->id,
                appointmentId: $appointment->id,
                actionUrl: route('appointments'),
            ),
        );
    }

    /**
     * Notify client, staff, and admins when an Admin manually assigns, reassigns, or overrides an appointment.
     */
    public function notifyAdminUpdatedAppointment(
        Appointment $appointment,
        string $summary,
        bool $isOverride = false,
        ?User $previousStaff = null,
    ): void {
        $appointment->loadMissing(['client', 'inquiry.services', 'services', 'assignedStaff']);
        $inquiry = $appointment->inquiry;

        if ($inquiry === null) {
            return;
        }

        if ($inquiry->client !== null && filled($inquiry->client->email)) {
            $manageUrl = $inquiry->manageUrl($appointment);

            $this->queueClientMail(new BookingUpdateMail(
                client: $inquiry->client,
                inquiry: $inquiry,
                appointment: $appointment->scheduled_date !== null ? $appointment : null,
                manageUrl: $manageUrl,
                emailSummary: $summary,
            ), $inquiry->id, $manageUrl);
        }

        $serviceList = $this->appointmentServiceLabel($appointment);
        $clientName = $inquiry->client?->name ?? __('Client');
        $recipients = $this->mergeRecipients($this->activeAdmins(), $appointment->assignedStaff, $previousStaff);

        $this->notifyUsers(
            $recipients,
            new BookingActivityNotification(
                title: $isOverride ? __('Dispatcher Override Applied') : __('Appointment Assignment Updated'),
                message: __(':client (:services) updated for :date (:window). Assigned to: :staff.', [
                    'client' => $clientName,
                    'services' => $serviceList,
                    'date' => $appointment->scheduled_date?->format('M j, Y') ?? __('Pending'),
                    'window' => $appointment->formattedTimeRange(),
                    'staff' => $appointment->assignedStaff?->name ?? __('Unassigned'),
                ]),
                eventType: $isOverride ? 'dispatcher_override' : 'admin_assigned',
                inquiryId: $inquiry->id,
                appointmentId: $appointment->id,
                actionUrl: route('appointments'),
                meta: ['is_override' => $isOverride],
            ),
        );
    }

    /**
     * Send a date-selection reminder email with the inquiry's signed management link.
     */
    public function sendDateSelectionReminder(Inquiry $inquiry, Appointment $unassignedAppointment): void
    {
        $inquiry->loadMissing(['client', 'services', 'appointments.services']);
        $unassignedAppointment->loadMissing(['services']);

        if ($inquiry->client === null || blank($inquiry->client->email)) {
            return;
        }

        $manageUrl = $inquiry->manageUrl();
        $serviceList = $this->appointmentServiceLabel($unassignedAppointment);

        $summary = __('Reminder: we are holding your inquiry for :services. Please use the button below to choose an available visit date.', [
            'services' => $serviceList,
        ]);

        $this->queueClientMail(new BookingUpdateMail(
            client: $inquiry->client,
            inquiry: $inquiry,
            appointment: null,
            rescheduleUrl: $manageUrl,
            manageUrl: $manageUrl,
            emailSummary: $summary,
            isDateReminder: true,
        ), $inquiry->id, $manageUrl);

        $unassignedAppointment->recordDateSelectionReminder();
    }

    /**
     * Send a client-safe reminder asking the client to pick another date/time because all staff are busy on the requested day/window.
     */
    public function sendStaffBusyRescheduleReminder(
        Inquiry $inquiry,
        Appointment $appointment,
        ?string $busyScheduleLabel = null,
    ): void {
        $inquiry->loadMissing(['client', 'services', 'appointments.services']);
        $appointment->loadMissing(['services']);

        if ($inquiry->client === null || blank($inquiry->client->email)) {
            return;
        }

        $manageUrl = $inquiry->manageUrl($appointment->status === 'unassigned' ? null : $appointment);
        $serviceList = $this->appointmentServiceLabel($appointment);
        $cleanSchedule = trim((string) $busyScheduleLabel);

        $summary = $cleanSchedule !== ''
            ? __('Thank you for your inquiry for :services. All of our staff are currently busy on :schedule, so we are unable to accommodate your visit at that time. Please use the button below to choose another available date and time.', [
                'services' => $serviceList,
                'schedule' => $cleanSchedule,
            ])
            : __('Thank you for your inquiry for :services. All of our staff are currently busy on your preferred schedule, so we are unable to accommodate your visit at that time. Please use the button below to choose another available date and time.', [
                'services' => $serviceList,
            ]);

        $serviceIds = ($appointment->services->isNotEmpty() ? $appointment->services : $inquiry->services)
            ->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->all();

        $rawSuggestions = $serviceIds !== []
            ? $this->availabilityService->getSingleAppointmentSuggestions(
                serviceIds: $serviceIds,
                city: (string) ($inquiry->city ?? ''),
                limit: 5,
                lookaheadDays: 14,
                inquiryId: $inquiry->id,
            )
            : [];

        $suggestions = array_map(static fn (array $slot): array => [
            'date' => $slot['date'],
            'formatted_date' => $slot['formatted_date'],
            'period' => $slot['period'],
            'label' => $slot['label'],
            'slot_type' => $slot['slot_type'],
        ], $rawSuggestions);

        $suggestionReason = $suggestions !== []
            ? __('Here are the next open arrival windows available for your visit:')
            : null;

        $this->queueClientMail(new BookingUpdateMail(
            client: $inquiry->client,
            inquiry: $inquiry,
            appointment: $appointment->status === 'unassigned' ? null : $appointment,
            rescheduleUrl: $manageUrl,
            manageUrl: $manageUrl,
            emailSummary: $summary,
            subjectLine: __('Action Required: Please Choose Another Date & Time for Your Visit'),
            isDateReminder: true,
            singleVisitSuggestions: $suggestions,
            singleVisitReason: $suggestionReason,
        ), $inquiry->id, $manageUrl);

        $appointment->recordDateSelectionReminder();
    }

    /**
     * Notify the client (via email) and assigned staff (via bell) when Admin dispatches an appointment to ongoing.
     */
    public function notifyAppointmentDispatched(Appointment $appointment): void
    {
        $appointment->loadMissing(['client', 'inquiry.services', 'services', 'assignedStaff']);
        $inquiry = $appointment->inquiry;

        if ($inquiry === null) {
            return;
        }

        $staffName = $appointment->assignedStaff?->name ?? __('Our technician');
        $serviceList = $this->appointmentServiceLabel($appointment);
        $dateText = $appointment->scheduled_date?->format('l, F j, Y') ?? __('your scheduled date');
        $windowText = $appointment->formattedTimeRange();

        if ($inquiry->client !== null && filled($inquiry->client->email)) {
            $manageUrl = $inquiry->manageUrl($appointment);
            $summary = __('Your assigned technician :staff has been dispatched for your :services visit on :date (:window) and will contact you by phone when nearby.', [
                'staff' => $staffName,
                'services' => $serviceList,
                'date' => $dateText,
                'window' => $windowText,
            ]);

            $this->queueClientMail(new BookingUpdateMail(
                client: $inquiry->client,
                inquiry: $inquiry,
                appointment: $appointment,
                manageUrl: $manageUrl,
                emailSummary: $summary,
                subjectLine: __('Technician Dispatched — Visit Ongoing'),
            ), $inquiry->id, $manageUrl);
        }

        $staff = $appointment->assignedStaff;

        if ($staff !== null && $staff->is_active) {
            $clientName = $inquiry->client?->name ?? __('Client');

            $staff->notify(new BookingActivityNotification(
                title: __('Visit Dispatched — Ongoing'),
                message: __('Admin dispatched your visit for :client (:services) on :date (:window). You can now update its outcome in Task Management.', [
                    'client' => $clientName,
                    'services' => $serviceList,
                    'date' => $appointment->scheduled_date?->format('M j, Y') ?? __('Pending'),
                    'window' => $windowText,
                ]),
                eventType: 'appointment_dispatched',
                inquiryId: $inquiry->id,
                appointmentId: $appointment->id,
                actionUrl: route('tasks'),
            ));
        }
    }

    /**
     * Notify active Admins (via bell) and the client (via email) when assigned Staff updates a dispatched visit status.
     */
    public function notifyStaffUpdatedStatus(
        Appointment $appointment,
        User $staff,
        string $newStatus,
        ?string $reason = null,
    ): void {
        $appointment->loadMissing(['client', 'inquiry.services', 'services', 'assignedStaff']);
        $inquiry = $appointment->inquiry;

        if ($inquiry === null) {
            return;
        }

        $clientName = $inquiry->client?->name ?? __('Client');
        $serviceList = $this->appointmentServiceLabel($appointment);
        $trimmedReason = $reason !== null ? trim($reason) : null;

        if ($inquiry->client !== null && filled($inquiry->client->email)) {
            $manageUrl = $inquiry->manageUrl($newStatus === 'cancelled' ? null : $appointment);

            [$subjectLine, $emailSummary] = match ($newStatus) {
                'quoted' => [
                    __('Booking Update — Quotation Prepared'),
                    __('Your technician :staff has finished the site assessment for :services and marked your appointment as quoted. Our team will follow up with your quotation details.', [
                        'staff' => $staff->name,
                        'services' => $serviceList,
                    ]),
                ],
                'completed' => [
                    __('Booking Update — Visit Completed'),
                    __('Your visit for :services handled by :staff has been marked as completed. Thank you for choosing :app!', [
                        'services' => $serviceList,
                        'staff' => $staff->name,
                        'app' => config('app.name'),
                    ]),
                ],
                'cancelled' => [
                    __('Booking Update — Visit Cancelled'),
                    filled($trimmedReason)
                        ? __('Your visit for :services has been marked as cancelled by :staff. Reason: :reason', [
                            'services' => $serviceList,
                            'staff' => $staff->name,
                            'reason' => $trimmedReason,
                        ])
                        : __('Your visit for :services has been marked as cancelled by :staff.', [
                            'services' => $serviceList,
                            'staff' => $staff->name,
                        ]),
                ],
                default => [
                    __('Booking Update — Appointment Status Changed'),
                    __('Your appointment for :services has been updated to :status.', [
                        'services' => $serviceList,
                        'status' => ucfirst($newStatus),
                    ]),
                ],
            };

            $this->queueClientMail(new BookingUpdateMail(
                client: $inquiry->client,
                inquiry: $inquiry,
                appointment: $newStatus === 'cancelled' ? null : $appointment,
                manageUrl: $manageUrl,
                emailSummary: $emailSummary,
                subjectLine: $subjectLine,
            ), $inquiry->id, $manageUrl);
        }

        $adminTitle = match ($newStatus) {
            'quoted' => __('Staff Marked Visit Quoted'),
            'completed' => __('Staff Marked Visit Completed'),
            'cancelled' => __('Staff Cancelled Visit'),
            default => __('Staff Updated Appointment Status'),
        };

        $adminMessage = filled($trimmedReason)
            ? __(':staff marked :client (:services) as :status. Reason: :reason', [
                'staff' => $staff->name,
                'client' => $clientName,
                'services' => $serviceList,
                'status' => ucfirst($newStatus),
                'reason' => Str::limit($trimmedReason, 140),
            ])
            : __(':staff marked :client (:services) as :status.', [
                'staff' => $staff->name,
                'client' => $clientName,
                'services' => $serviceList,
                'status' => ucfirst($newStatus),
            ]);

        $this->notifyUsers(
            $this->activeAdmins(),
            new BookingActivityNotification(
                title: $adminTitle,
                message: $adminMessage,
                eventType: 'staff_status_updated',
                inquiryId: $inquiry->id,
                appointmentId: $appointment->id,
                actionUrl: route('appointments'),
                meta: [
                    'staff_id' => $staff->id,
                    'status' => $newStatus,
                    'reason' => $trimmedReason,
                ],
            ),
        );
    }

    /**
     * Notify active Admins (via bell) when a staff member records an internal inquiry note.
     */
    public function notifyStaffAddedNote(InquiryNote $note): void
    {
        $note->loadMissing(['author', 'inquiry.client', 'appointment']);

        $authorName = $note->author?->name ?? __('Staff');
        $clientName = $note->inquiry?->client?->name ?? __('Client');

        $this->notifyUsers(
            $this->activeAdmins(),
            new BookingActivityNotification(
                title: __('New Staff Inquiry Note'),
                message: __(':staff added a note on Inquiry #:id (:client): ":excerpt"', [
                    'staff' => $authorName,
                    'id' => $note->inquiry_id,
                    'client' => $clientName,
                    'excerpt' => Str::limit(trim($note->note), 140),
                ]),
                eventType: 'staff_inquiry_note',
                inquiryId: $note->inquiry_id,
                appointmentId: $note->appointment_id,
                actionUrl: route('appointments'),
                meta: [
                    'note_id' => $note->id,
                    'author_id' => $note->user_id,
                ],
            ),
        );
    }

    /**
     * Build 1-appointment date suggestions and reason for the confirmation email when visits span different slots or include unassigned services.
     *
     * @param  Collection<int, Appointment>  $appointments
     * @return array{
     *     0: list<array{date: string, formatted_date: string, period: string, label: string, slot_type: string}>,
     *     1: ?string
     * }
     */
    protected function buildSingleVisitEmailSuggestion(
        Inquiry $inquiry,
        Collection $appointments,
        int $scheduledCount,
        int $unassignedCount,
    ): array {
        $distinctScheduledSlots = $appointments
            ->filter(fn (Appointment $appointment): bool => $appointment->status !== 'unassigned' && $appointment->scheduled_date !== null)
            ->map(fn (Appointment $appointment): string => sprintf(
                '%s|%s|%s',
                $appointment->scheduled_date->toDateString(),
                (string) $appointment->start_time,
                (string) $appointment->end_time,
            ))
            ->unique()
            ->count();

        if ($unassignedCount === 0 && $distinctScheduledSlots <= 1) {
            return [[], null];
        }

        $serviceIds = $inquiry->services
            ->pluck('id')
            ->map(fn (int|string $id): int => (int) $id)
            ->all();

        if ($serviceIds === []) {
            return [[], null];
        }

        $rawSuggestions = $this->availabilityService->getSingleAppointmentSuggestions(
            serviceIds: $serviceIds,
            city: (string) ($inquiry->city ?? ''),
            limit: 5,
            lookaheadDays: 14,
            inquiryId: $inquiry->id,
        );

        if ($rawSuggestions === []) {
            return [[], null];
        }

        $suggestions = array_map(static fn (array $slot): array => [
            'date' => $slot['date'],
            'formatted_date' => $slot['formatted_date'],
            'period' => $slot['period'],
            'label' => $slot['label'],
            'slot_type' => $slot['slot_type'],
        ], $rawSuggestions);

        $isMultiService = count($serviceIds) > 1;

        $reason = match (true) {
            ! $isMultiService => __(
                'Your preferred arrival window is already at capacity. Here are the next open dates available for your visit:'
            ),
            $scheduledCount > 0 && $unassignedCount > 0 => __(
                'Your preferred dates could not fit every service into a single visit because a qualified specialist was already booked or reached our cross-city arrival window limit. If you prefer 1 combined visit instead, these upcoming openings are available:'
            ),
            $distinctScheduledSlots > 1 => __(
                'Your requested services were scheduled across separate dates or arrival windows because no single multi-skilled specialist was free on your preferred slot. If you prefer 1 combined visit instead, these upcoming openings are available:'
            ),
            default => __(
                'Our qualified specialist(s) on your 1st and 2nd choice dates were already booked or capped for another city in that arrival window. Here are upcoming dates available for 1 complete visit:'
            ),
        };

        return [$suggestions, $reason];
    }

    protected function appointmentServiceLabel(Appointment $appointment): string
    {
        $names = $appointment->services->pluck('service_name');

        if ($names->isEmpty() && $appointment->inquiry !== null) {
            $names = $appointment->inquiry->services->pluck('service_name');
        }

        return $names->join(', ') ?: __('requested service');
    }

    /**
     * @param  EloquentCollection<int, User>  $admins
     * @return Collection<int, User>
     */
    protected function mergeRecipients(EloquentCollection $admins, ?User ...$staffMembers): Collection
    {
        $merged = $admins->collect();

        foreach ($staffMembers as $staff) {
            if ($staff !== null && $staff->is_active) {
                $merged->push($staff);
            }
        }

        return $merged->unique('id')->values();
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    protected function notifyUsers(Collection $recipients, BookingActivityNotification $notification): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, $notification);
    }

    protected function queueClientMail(BookingUpdateMail $mailable, int $inquiryId, string $manageUrl): void
    {
        try {
            Mail::to($mailable->client->email)->queue($mailable);

            if (app()->isLocal()) {
                Log::info("Client manage booking link (Inquiry #{$inquiryId}): {$manageUrl}");
            }
        } catch (Throwable $e) {
            Log::error('Booking email failed: '.$e->getMessage());
        }
    }
}
