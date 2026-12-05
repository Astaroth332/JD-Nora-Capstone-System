<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class BookingUpdateMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public int $timeout = 60;

    /**
     * Create a new message instance.
     *
     * @param  list<array{date: string, formatted_date: string, period: string, label: string, slot_type: string}>  $singleVisitSuggestions
     */
    public function __construct(
        public Client $client,
        public Inquiry $inquiry,
        public ?Appointment $appointment = null,
        public ?string $rescheduleUrl = null,
        public ?string $manageUrl = null,
        public ?string $emailSummary = null,
        public ?string $subjectLine = null,
        public bool $isDateReminder = false,
        public array $singleVisitSuggestions = [],
        public ?string $singleVisitReason = null,
    ) {
        $this->manageUrl ??= $inquiry->manageUrl($appointment);
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        if (filled($this->subjectLine)) {
            return new Envelope(subject: (string) $this->subjectLine);
        }

        if ($this->isDateReminder) {
            return new Envelope(subject: 'Action Required: Choose an Available Date for Your Service');
        }

        $statuses = $this->inquiry->appointments()->pluck('status');
        $hasConfirmed = $statuses->contains(
            fn (string $status): bool => in_array($status, ['pending', 'ongoing', 'quoted', 'confirmed'], true)
        );
        $hasUnassigned = $statuses->contains('unassigned');

        if (! $hasConfirmed && $this->appointment !== null && $this->appointment->status !== 'unassigned') {
            $hasConfirmed = true;
        }

        $subject = match (true) {
            $hasConfirmed && $hasUnassigned => 'Booking Update — Confirmed Visits & Action Required',
            $hasConfirmed => 'Appointment Confirmed & Scheduled',
            $hasUnassigned => 'Inquiry Received — Choose an Available Schedule',
            default => 'Inquiry Received - Preferred Time Slots Unavailable',
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $this->inquiry->loadMissing(['services', 'appointments.services', 'appointments.assignedStaff']);

        /** @var Collection<int, Appointment> $appointments */
        $appointments = $this->inquiry->appointments
            ->sortBy([
                fn (Appointment $item): int => $item->scheduled_date === null ? 1 : 0,
                fn (Appointment $item): string => $item->scheduled_date?->toDateString() ?? '9999-12-31',
                fn (Appointment $item): string => (string) ($item->start_time ?? '23:59:59'),
            ])
            ->values();

        if ($appointments->isEmpty() && $this->appointment !== null) {
            $appointments = collect([$this->appointment->loadMissing(['services', 'assignedStaff'])]);
        }

        $confirmedAppointments = $appointments
            ->filter(fn (Appointment $item): bool => in_array($item->status, ['pending', 'ongoing', 'quoted', 'confirmed'], true) && $item->scheduled_date !== null)
            ->values();

        $unassignedAppointments = $appointments
            ->filter(fn (Appointment $item): bool => $item->status === 'unassigned')
            ->values();

        return new Content(
            view: 'emails.booking-update',
            text: 'emails.booking-update-text',
            with: [
                'confirmedAppointments' => $confirmedAppointments,
                'unassignedAppointments' => $unassignedAppointments,
                'summaryText' => $this->emailSummary,
                'singleVisitSuggestions' => $this->singleVisitSuggestions,
                'singleVisitReason' => $this->singleVisitReason,
                'isMultiServiceSuggestion' => $this->inquiry->services->count() > 1,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
