<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    public const MODIFICATION_CUTOFF_HOURS = 24;

    public const FOLLOW_UP_THRESHOLD_HOURS = 24;

    /**
     * @var list<string>
     */
    public const STATUSES = ['unassigned', 'pending', 'ongoing', 'quoted', 'completed', 'cancelled'];

    /**
     * @var list<string>
     */
    public const ACTIVE_STATUSES = ['pending', 'ongoing'];

    /**
     * Appointment statuses where a technician has officially been dispatched and their name can be shown to the client.
     *
     * @var list<string>
     */
    public const DISPATCHED_STATUSES = ['ongoing', 'quoted', 'completed'];

    /**
     * @var list<string>
     */
    public const BOOKING_SOURCES = ['ai', 'fallback'];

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
        'booking_source',
        'ai_reasoning',
        'start_time',
        'end_time',
        'reminder_sent_at',
        'date_reminder_sent_at',
        'date_reminder_count',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'reminder_sent_at' => 'datetime',
        'date_reminder_sent_at' => 'datetime',
        'date_reminder_count' => 'integer',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /**
     * Staff member assigned to handle this appointment.
     */
    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Services bundled into this appointment visit.
     *
     * @return BelongsToMany<Service, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'appointment_service')
            ->withTimestamps();
    }

    /**
     * Internal notes attached to this appointment.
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
     * Combined start datetime for cutoff calculations and signed URL lifetimes.
     */
    public function scheduledAt(): ?CarbonImmutable
    {
        if ($this->scheduled_date === null || $this->start_time === null) {
            return null;
        }

        return CarbonImmutable::parse(
            $this->scheduled_date->toDateString().' '.$this->start_time
        );
    }

    /**
     * Human-readable time slot range (e.g. "8:00 AM – 12:00 PM").
     */
    public function formattedTimeRange(): string
    {
        if ($this->start_time === null || $this->end_time === null) {
            return 'To be scheduled';
        }

        $start = CarbonImmutable::parse($this->start_time)->format('g:i A');
        $end = CarbonImmutable::parse($this->end_time)->format('g:i A');

        return "{$start} – {$end}";
    }

    /**
     * Determine whether the appointment is within the modification cutoff window.
     */
    public function isWithinCutoff(int $hours = self::MODIFICATION_CUTOFF_HOURS): bool
    {
        $scheduledAt = $this->scheduledAt();

        if ($scheduledAt === null) {
            return false;
        }

        return ! now()->lt($scheduledAt->subHours($hours));
    }

    /**
     * Determine whether the client can still modify (reschedule/cancel) this appointment.
     */
    public function canModify(): bool
    {
        if (in_array($this->status, ['quoted', 'completed', 'cancelled'], true)) {
            return false;
        }

        if ($this->status === 'unassigned') {
            return true;
        }

        return ! $this->isWithinCutoff();
    }

    /**
     * Generate a temporary signed URL for the 24-hour appointment reminder page.
     */
    public function reminderUrl(): string
    {
        $scheduledAt = $this->scheduledAt();
        $expiresAt = $scheduledAt !== null
            ? $scheduledAt->addHours(self::MODIFICATION_CUTOFF_HOURS)
            : now()->addDays(14);

        return URL::temporarySignedRoute(
            'client.appointment.reminder',
            $expiresAt,
            ['appointment' => $this->id],
        );
    }

    /**
     * Determine whether this appointment has been officially dispatched by Admin.
     */
    public function isDispatched(): bool
    {
        return in_array($this->status, self::DISPATCHED_STATUSES, true);
    }

    /**
     * Return the assigned technician's name only once the visit has been dispatched.
     */
    public function clientVisibleStaffName(): ?string
    {
        if (! $this->isDispatched()) {
            return null;
        }

        return $this->assignedStaff?->name;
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

        $scheduledAt = $this->scheduledAt();

        if ($scheduledAt === null) {
            return false;
        }

        $now = now();

        return $scheduledAt->gt($now) && $scheduledAt->lte($now->addHours(self::MODIFICATION_CUTOFF_HOURS));
    }

    /**
     * Determine whether an unassigned appointment has gone at least $hours without the client choosing a date (or since the last reminder).
     */
    public function needsDateFollowUp(int $hours = self::FOLLOW_UP_THRESHOLD_HOURS): bool
    {
        if ($this->status !== 'unassigned') {
            return false;
        }

        $reference = $this->date_reminder_sent_at ?? $this->created_at;

        if ($reference === null) {
            return false;
        }

        return $reference->lte(now()->subHours($hours));
    }

    /**
     * Scope unassigned appointments that have exceeded the client response follow-up threshold.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeNeedsDateFollowUp(Builder $query, int $hours = self::FOLLOW_UP_THRESHOLD_HOURS): Builder
    {
        $cutoff = now()->subHours($hours)->toDateTimeString();

        return $query
            ->where('status', 'unassigned')
            ->whereRaw('COALESCE(date_reminder_sent_at, created_at) <= ?', [$cutoff]);
    }

    /**
     * Persist that Admin sent a date-selection / staff-busy follow-up reminder email.
     */
    public function recordDateSelectionReminder(): void
    {
        $now = now();

        static::query()
            ->whereKey($this->getKey())
            ->update([
                'date_reminder_sent_at' => $now,
                'date_reminder_count' => DB::raw('COALESCE(date_reminder_count, 0) + 1'),
            ]);

        $this->date_reminder_sent_at = $now;
        $this->date_reminder_count = ((int) $this->date_reminder_count) + 1;
    }

    /**
     * Return a compact elapsed-time label showing how long this booking has been awaiting a client date selection.
     */
    public function waitingDurationLabel(): string
    {
        if ($this->created_at === null) {
            return __('just now');
        }

        $totalMinutes = max(0, (int) $this->created_at->diffInMinutes(now()));

        if ($totalMinutes < 60) {
            return $totalMinutes <= 1 ? __('just now') : "{$totalMinutes}m";
        }

        $totalHours = (int) floor($totalMinutes / 60);

        if ($totalHours < 24) {
            return "{$totalHours}h";
        }

        $days = (int) floor($totalHours / 24);
        $remHours = $totalHours % 24;

        return $remHours > 0 ? "{$days}d {$remHours}h" : "{$days}d";
    }
}
