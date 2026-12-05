<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\InquiryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

class Inquiry extends Model
{
    /** @use HasFactory<InquiryFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    public const STATUSES = ['pending', 'confirmed', 'cancelled'];

    protected $fillable = [
        'client_id',
        'city',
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

    /**
     * Many-to-many: an inquiry can include multiple services.
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'inquiries_services');
    }

    /**
     * Primary / first appointment linked to this inquiry (kept for backward compatibility).
     */
    public function appointment(): HasOne
    {
        return $this->hasOne(Appointment::class);
    }

    /**
     * All site-visit appointments spawned by this inquiry.
     *
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Internal notes recorded by staff and admins for this inquiry.
     *
     * @return HasMany<InquiryNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(InquiryNote::class)
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * Generate a temporary signed URL allowing the guest client to manage this inquiry and its appointments.
     */
    public function manageUrl(?Appointment $appointment = null): string
    {
        /** @var Collection<int, Appointment> $appointments */
        $appointments = $this->relationLoaded('appointments')
            ? $this->appointments->collect()
            : $this->appointments()->get();

        if ($appointment !== null && ! $appointments->contains('id', $appointment->id)) {
            $appointments->push($appointment);
        }

        $hasUnassigned = $appointments->contains(
            fn (Appointment $item): bool => $item->status === 'unassigned'
        );

        /** @var CarbonImmutable|null $latestScheduledAt */
        $latestScheduledAt = $appointments
            ->map(fn (Appointment $item): ?CarbonImmutable => $item->scheduledAt())
            ->filter()
            ->sortByDesc(fn (CarbonImmutable $date): int => $date->timestamp)
            ->first();

        $fourteenDaysFromNow = CarbonImmutable::instance(now())->addDays(14);

        if ($latestScheduledAt !== null) {
            $scheduledExpiry = $latestScheduledAt->addHours(Appointment::MODIFICATION_CUTOFF_HOURS);

            $expiresAt = $hasUnassigned && $fourteenDaysFromNow->gt($scheduledExpiry)
                ? $fourteenDaysFromNow
                : $scheduledExpiry;
        } else {
            $expiresAt = $fourteenDaysFromNow;
        }

        return URL::temporarySignedRoute(
            'client.inquiry.manage',
            $expiresAt,
            ['inquiry' => $this->id],
        );
    }

    /**
     * Recompute and persist this inquiry's confirmation status from its child appointments.
     *
     * Rules (Option A):
     * - All child appointments cancelled -> 'cancelled'
     * - Any child appointment unassigned (or no appointments yet, unless already cancelled) -> 'pending'
     * - At least one scheduled appointment and zero unassigned appointments -> 'confirmed'
     */
    public function syncStatusFromAppointments(): string
    {
        $statuses = $this->appointments()->pluck('status');

        if ($statuses->isEmpty()) {
            $targetStatus = $this->status === 'cancelled' ? 'cancelled' : 'pending';
        } elseif ($statuses->every(fn (string $status): bool => $status === 'cancelled')) {
            $targetStatus = 'cancelled';
        } elseif ($statuses->contains('unassigned')) {
            $targetStatus = 'pending';
        } else {
            $targetStatus = 'confirmed';
        }

        if ($this->status !== $targetStatus) {
            $this->update(['status' => $targetStatus]);
        }

        return $targetStatus;
    }

    /**
     * Determine whether any appointment under this inquiry has already been quoted.
     */
    public function hasQuotedAppointment(): bool
    {
        if ($this->relationLoaded('appointments')) {
            return $this->appointments->contains(
                fn (Appointment $appointment): bool => $appointment->status === 'quoted'
            );
        }

        return $this->appointments()->where('status', 'quoted')->exists();
    }

    /**
     * Determine whether the client is allowed to edit inquiry details.
     */
    public function canEditDetails(?Appointment $appointment = null): bool
    {
        if ($this->status === 'cancelled' || $this->hasQuotedAppointment()) {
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

        return $this->status !== 'cancelled' && ! $this->hasQuotedAppointment();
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
