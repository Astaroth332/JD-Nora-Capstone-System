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
     */
    public function __construct(
        public Client $client,
        public Inquiry $inquiry,
        public ?Appointment $appointment = null,
        public ?string $rescheduleUrl = null,
        public ?string $manageUrl = null,
    ) {
        $this->manageUrl ??= $inquiry->manageUrl($appointment);
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->appointment
                ? 'Appointment Confirmed & Scheduled'
                : 'Inquiry Received - Preferred Time Slots Unavailable',
        );
    }

    public function content(): Content
    {
        $this->inquiry->loadMissing('services');

        return new Content(
            view: 'emails.booking-update',
            text: 'emails.booking-update-text',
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
