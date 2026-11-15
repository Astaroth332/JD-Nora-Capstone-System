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

class BookingUpdateMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
   public function __construct(
        public Client $client,
        public Inquiry $inquiry,
        public ?Appointment $appointment = null,
    ) {}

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
        return new Content(view: 'emails.booking-update');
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
