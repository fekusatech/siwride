<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ZonePricingRule extends Model
{
    protected $fillable = [
        'pickup_zone_id',
        'dropoff_zone_id',
        'base_price',
        'price_per_km',
        'minimum_price',
        'distance_km',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'price_per_km' => 'decimal:2',
            'minimum_price' => 'decimal:2',
            'distance_km' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function pickupZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'pickup_zone_id');
    }

    public function dropoffZone(): BelongsTo
    {
        return $this->belongsTo(Zone::class, 'dropoff_zone_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Calculate the booking price for this zone pair.
     *
     * Without a vehicle: max(minimum_price, base_price + distance_km × rule.price_per_km).
     *
     * With a vehicle, every category prices off one shared "standard" fare so the
     * ladder always holds (a bigger vehicle can never cost the same as a smaller one):
     * standard = max(minimum_price, base_price + distance_km × cheapest category price_per_km),
     * price = charm-rounded(standard × vehicle.price_multiplier).
     */
    public function calculate(?VehicleCategory $vehicle = null, ?float $exactDistanceKm = null): float
    {
        $dist = $exactDistanceKm !== null ? $exactDistanceKm : (float) $this->distance_km;

        if (! $vehicle) {
            return max((float) $this->base_price + ($dist * (float) $this->price_per_km), (float) $this->minimum_price);
        }

        // ponytail: per-km comes from the cheapest category only; per-vehicle per-km rates are ignored in favour of price_multiplier.
        $standardPerKm = once(fn (): float => (float) VehicleCategory::query()->min('price_per_km'));
        $standard = max((float) $this->base_price + ($dist * $standardPerKm), (float) $this->minimum_price);

        return self::charmRound($standard * (float) ($vehicle->price_multiplier ?? 1));
    }

    /**
     * Round up to the next thousand, then drop a round ten-thousand by 1.000 (190.000 → 189.000).
     */
    public static function charmRound(float $price): float
    {
        $rounded = (int) ceil(round($price, 2) / 1000) * 1000;

        return (float) ($rounded > 0 && $rounded % 10000 === 0 ? $rounded - 1000 : $rounded);
    }
}
