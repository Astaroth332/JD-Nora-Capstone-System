<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

#[Fillable(['key', 'value'])]
class SystemSetting extends Model
{
    public const VEHICLE_CAPACITY_KEY = 'vehicle_capacity';

    public const VEHICLE_CAPACITY_CACHE_KEY = 'system_settings.vehicle_capacity';

    public const DEFAULT_VEHICLE_CAPACITY = 3;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * Get the configured number of company vehicles available per arrival window.
     */
    public static function vehicleCapacity(): int
    {
        $cached = Cache::rememberForever(self::VEHICLE_CAPACITY_CACHE_KEY, function (): int {
            $raw = self::query()
                ->where('key', self::VEHICLE_CAPACITY_KEY)
                ->value('value');

            if ($raw === null || ! is_numeric($raw)) {
                return self::DEFAULT_VEHICLE_CAPACITY;
            }

            return max(1, (int) $raw);
        });

        return max(1, (int) $cached);
    }

    /**
     * Persist the number of company vehicles available per arrival window and clear cache.
     */
    public static function setVehicleCapacity(int $count): void
    {
        $normalized = max(1, $count);

        self::query()->updateOrCreate(
            ['key' => self::VEHICLE_CAPACITY_KEY],
            ['value' => (string) $normalized],
        );

        Cache::forget(self::VEHICLE_CAPACITY_CACHE_KEY);
    }
}
