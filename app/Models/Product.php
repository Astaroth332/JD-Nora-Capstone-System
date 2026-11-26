<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'product_name',
    'brand',
    'service_id',
    'img_path',
    'unit_price',
    'is_active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Resolve the public URL for the product thumbnail, if set.
     */
    public function imageUrl(): ?string
    {
        if (blank($this->img_path)) {
            return null;
        }

        if (str_starts_with($this->img_path, 'http://') || str_starts_with($this->img_path, 'https://')) {
            return $this->img_path;
        }

        if (str_starts_with($this->img_path, 'images/')) {
            return asset($this->img_path);
        }

        return Storage::disk('public')->url($this->img_path);
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsToMany<Supplier, $this>
     */
    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'product_supplier')
            ->withTimestamps();
    }
}
