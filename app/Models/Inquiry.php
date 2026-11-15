<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Inquiry extends Model
{
    protected $fillable = [
        'client_id', 
        'first_date_time_choice', 
        'second_date_time_choice', 
        'job_description', 
        'status'
    ];

    protected $casts = [
        'first_date_time_choice' => 'datetime',
        'second_date_time_choice' => 'datetime',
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
}