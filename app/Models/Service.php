<?php

namespace App\Models;

use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<Supplier, $this>
     */
    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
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
