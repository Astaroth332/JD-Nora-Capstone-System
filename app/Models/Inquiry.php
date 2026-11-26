<?php

namespace App\Models;

use Database\Factories\InquiryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

class Inquiry extends Model
{
    /** @use HasFactory<InquiryFactory> */
    use HasFactory;

    protected $fillable = [
        'client_id',
        'first_date_choice',
        'second_date_choice',
        'preferred_time',
        'job_description',
        'status',
    ];

    protected $casts = [
        'first_date_choice' => 'date',
        'second_date_choice' => 'date',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    // Many-to-Many: An inquiry can include multiple services
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'inquiries_services');
    }

    // One-to-One: An inquiry converts into one final appointment
    public function appointment(): HasOne
    {
        return $this->hasOne(Appointment::class);
    }

    /**
     * Generate a temporary signed URL allowing the guest client to manage this inquiry and appointment.
     */
    public function manageUrl(?Appointment $appointment = null): string
    {
        $appointment ??= $this->appointment;

        $expiresAt = $appointment !== null
            ? $appointment->scheduledAt()->addHours(24)
            : now()->addDays(14);

        return URL::temporarySignedRoute(
            'client.inquiry.manage',
            $expiresAt,
            ['inquiry' => $this->id],
        );
    }

    /**
     * Determine whether the client is allowed to edit inquiry details.
     */
    public function canEditDetails(?Appointment $appointment = null): bool
    {
        if (in_array($this->status, ['quoted', 'completed', 'cancelled'], true)) {
            return false;
        }

        $appointment ??= $this->appointment;

        if ($appointment !== null) {
            return $appointment->canModify();
        }

        return true;
    }

    /**
     * Determine whether the client is allowed to reschedule or cancel the booking.
     */
    public function canRescheduleOrCancel(?Appointment $appointment = null): bool
    {
        $appointment ??= $this->appointment;

        if ($appointment !== null) {
            return $appointment->canModify();
        }

        return ! in_array($this->status, ['completed', 'cancelled'], true);
    }

    /**
     * Determine whether any self-service modification action is currently unlocked.
     */
    public function canModify(?Appointment $appointment = null): bool
    {
        $appointment ??= $this->appointment;

        return $this->canEditDetails($appointment) || $this->canRescheduleOrCancel($appointment);
    }
}
