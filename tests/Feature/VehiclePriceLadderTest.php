<?php

use App\Models\VehicleCategory;
use App\Models\Zone;
use App\Models\ZonePricingRule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function ladderVehicle(string $title, float $perKm, float $multiplier): VehicleCategory
{
    return VehicleCategory::create([
        'title' => $title,
        'slug' => str($title)->slug(),
        'vehicle_type' => 'sedan',
        'base_price' => 0,
        'price_per_km' => $perKm,
        'price_multiplier' => $multiplier,
    ]);
}

beforeEach(function () {
    $zone = Zone::create(['name' => 'Z', 'is_active' => true, 'coordinates' => [['lat' => 0, 'lng' => 0], ['lat' => 0, 'lng' => 1], ['lat' => 1, 'lng' => 1]]]);
    $this->rule = ZonePricingRule::create([
        'pickup_zone_id' => $zone->id,
        'dropoff_zone_id' => $zone->id,
        'base_price' => 50000,
        'price_per_km' => 25000,
        'minimum_price' => 190000,
        'is_active' => true,
    ]);
    $this->standard = ladderVehicle('Standard', 7500, 1.00);
    $this->van = ladderVehicle('Van', 30000, 1.60);
    $this->minibus = ladderVehicle('Minibus', 45000, 2.30);
});

it('never prices a bigger vehicle the same as a smaller one on a short trip', function () {
    expect($this->rule->calculate($this->standard, 4.4))->toBe(189000.0)
        ->and($this->rule->calculate($this->van, 4.4))->toBe(304000.0)
        ->and($this->rule->calculate($this->minibus, 4.4))->toBe(437000.0);
});

it('scales every vehicle off the cheapest per-km rate on long trips', function () {
    // standard = 50.000 + 25 × 7.500 = 237.500
    expect($this->rule->calculate($this->standard, 25))->toBe(238000.0)
        ->and($this->rule->calculate($this->van, 25))->toBe(379000.0)
        ->and($this->rule->calculate($this->minibus, 25))->toBe(547000.0);
});

it('charm-rounds prices up to the thousand and off round ten-thousands', function (float $in, float $out) {
    expect(ZonePricingRule::charmRound($in))->toBe($out);
})->with([
    [190000, 189000],
    [300000, 299000],
    [245000, 245000],
    [251100, 252000],
    [0, 0],
]);

it('keeps the vehicle-less fallback formula unchanged', function () {
    expect($this->rule->calculate(null, 10))->toBe(300000.0);
});
