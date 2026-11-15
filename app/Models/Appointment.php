<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appointment extends Model
{
    protected $fillable = [
        'client_id', 
        'inquiry_id', 
        'user_id', 
        'scheduled_date_time', 
        'status', 
    ];

    protected $casts = [
        'scheduled_date_time' => 'datetime',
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
        return $this->belongsTo(User::class);
    }
}