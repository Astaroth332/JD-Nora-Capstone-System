<?php

namespace App\Models;

use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    protected $fillable = ['service_name', 'short_description', 'long_description', 'is_active', 'image_path'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Inquiry, $this>
     */
    public function inquiries(): BelongsToMany
    {
        return $this->belongsToMany(Inquiry::class, 'inquiries_services');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'service_user')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'service_user')
            ->where('users.role', 'staff')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Appointment, $this>
     */
    public function appointments(): BelongsToMany
    {
        return $this->belongsToMany(Appointment::class, 'appointment_service')
            ->withTimestamps();
    }

    public function iconName(): string
    {
        $name = Str::lower($this->service_name);

        return match (true) {
            Str::contains($name, ['solar']) => 'sun',
            Str::contains($name, ['cctv', 'camera', 'security']) => 'video-camera',
            Str::contains($name, ['electrical', 'wiring', 'power']) => 'bolt',
            Str::contains($name, ['plumbing', 'piping', 'water']) => 'wrench-screwdriver',
            Str::contains($name, ['metal', 'weld', 'steel', 'fabrication']) => 'fire',
            Str::contains($name, ['carpentry', 'fit-out', 'renovation', 'interior']) => 'home-modern',
            default => 'building-office-2',
        };
    }
}
