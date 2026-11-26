<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    public const MODIFICATION_CUTOFF_HOURS = 24;

    /**
     * @var list<string>
     */
    public const ACTIVE_STATUSES = ['pending', 'ongoing'];

    /**
     * @var array<string, array{start: string, end: string, label: string}>
     */
    public const SLOT_TIMES = [
        'morning' => [
            'start' => '08:00:00',
            'end' => '12:00:00',
            'label' => 'Morning (8:00 AM – 12:00 PM)',
        ],
        'afternoon' => [
            'start' => '13:00:00',
            'end' => '17:00:00',
            'label' => 'Afternoon (1:00 PM – 5:00 PM)',
        ],
    ];

    protected $fillable = [
        'client_id',
        'inquiry_id',
        'user_id',
        'scheduled_date',
        'status',
        'start_time',
        'end_time',
        'reminder_sent_at',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'reminder_sent_at' => 'datetime',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    // Staff member assigned to handle this appointment
    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Combined start datetime for cutoff calculations and signed URL lifetimes.
     */
    public function scheduledAt(): CarbonImmutable
    {
        return CarbonImmutable::parse(
            $this->scheduled_date->toDateString().' '.$this->start_time
        );
    }

    /**
     * Human-readable time slot range (e.g. "8:00 AM – 12:00 PM").
     */
    public function formattedTimeRange(): string
    {
        $start = CarbonImmutable::parse($this->start_time)->format('g:i A');
        $end = CarbonImmutable::parse($this->end_time)->format('g:i A');

        return "{$start} – {$end}";
    }

    /**
     * Determine whether the appointment is within the modification cutoff window.
     */
    public function isWithinCutoff(int $hours = self::MODIFICATION_CUTOFF_HOURS): bool
    {
        return ! now()->lt($this->scheduledAt()->subHours($hours));
    }

    /**
     * Determine whether the client can still modify (reschedule/cancel) this appointment.
     */
    public function canModify(): bool
    {
        if (in_array($this->status, ['completed', 'cancelled'], true)) {
            return false;
        }

        return ! $this->isWithinCutoff();
    }

    /**
     * Generate a temporary signed URL for the 24-hour appointment reminder page.
     */
    public function reminderUrl(): string
    {
        return URL::temporarySignedRoute(
            'client.appointment.reminder',
            $this->scheduledAt()->addHours(self::MODIFICATION_CUTOFF_HOURS),
            ['appointment' => $this->id],
        );
    }

    /**
     * Determine whether this appointment is inside its final 24-hour reminder window.
     */
    public function isDueForReminder(): bool
    {
        if (! in_array($this->status, self::ACTIVE_STATUSES, true)) {
            return false;
        }

        if ($this->reminder_sent_at !== null) {
            return false;
        }

        $now = now();
        $scheduledAt = $this->scheduledAt();

        return $scheduledAt->gt($now) && $scheduledAt->lte($now->addHours(self::MODIFICATION_CUTOFF_HOURS));
    }
}
