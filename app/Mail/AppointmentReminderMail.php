<?php

namespace App\Mail;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AppointmentReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public int $timeout = 60;

    public string $reminderUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public Appointment $appointment,
        ?string $reminderUrl = null,
    ) {
        $this->appointment->loadMissing(['client', 'inquiry.services', 'assignedStaff']);
        $this->reminderUrl = $reminderUrl ?? $this->appointment->reminderUrl();
        $this->afterCommit();
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Appointment Reminder: '.$this->appointment->scheduled_date->format('M j, Y').' - '.config('app.name'),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $this->appointment->loadMissing(['client', 'inquiry.services', 'assignedStaff']);

        return new Content(
            view: 'emails.appointment-reminder',
            text: 'emails.appointment-reminder-text',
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
