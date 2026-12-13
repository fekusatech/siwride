<?php

use App\Models\VehicleCategory;
use App\Services\CustomerOrderPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * Helper that posts an order with the given date/time and returns the response.
 *
 * @param  string  $date  Y-m-d
 * @param  string  $time  H:i
 */
function postOrder(string $date, string $time): TestResponse
{
    $category = VehicleCategory::first();

    return test()->post(route('orders.store'), [
        'customer_name' => 'John Doe',
        'email' => 'john@example.com',
        'customer_phone' => '1234567890',
        'pickup_address' => 'Airport',
        'dropoff_address' => 'Hotel',
        'date' => $date,
        'time' => $time,
        'passengers' => 2,
        'vehicle_category_id' => $category->id,
    ]);
}

beforeEach(function () {
    $this->travelTo(now()->setTime(12, 0));
    VehicleCategory::query()->create([
        'slug' => 'booking-time-test', 'title' => 'Test vehicle', 'base_price' => 100000,
        'price_per_km' => 1000, 'vehicle_type' => 'economy',
    ]);
    Mail::fake();
    $this->mock(CustomerOrderPaymentService::class)
        ->shouldReceive('createInvoice')
        ->andReturn('https://checkout.xendit.co/example');
});

// ──────────────────────────────────────────────────────────────────────────────
// Bookings that must be REJECTED
// ──────────────────────────────────────────────────────────────────────────────

test('rejects a pickup time in the past for today', function () {
    // 25 minutes ago — clearly stale, outside both the 30-minute buffer and
    // the 10-minute grace period, so it must be rejected.
    $time = now()->subMinutes(25)->format('H:i');

    postOrder(now()->format('Y-m-d'), $time)
        ->assertSessionHasErrors(['time']);
});

test('rejects a pickup time that is 15 minutes too early (beyond grace period)', function () {
    // The customer would have needed 30 min lead time, so 15 min from now is
    // 15 minutes short of the 30-minute buffer.
    // Grace covers only 10 minutes — the remaining 5-minute gap must be rejected.
    $time = now()->addMinutes(15)->format('H:i');

    postOrder(now()->format('Y-m-d'), $time)
        ->assertSessionHasErrors(['time']);
});

// ──────────────────────────────────────────────────────────────────────────────
// Bookings that must be ACCEPTED
// ──────────────────────────────────────────────────────────────────────────────

test('accepts a pickup time 45 minutes from now (well within the buffer)', function () {
    $time = now()->addMinutes(45)->format('H:i');

    postOrder(now()->format('Y-m-d'), $time)
        ->assertSessionDoesntHaveErrors(['time']);
});

test('accepts a pickup time exactly at the 30-minute buffer boundary', function () {
    // Round up to the nearest 5-minute slot, matching the frontend rounding.
    $min = now()->addMinutes(30);
    $remainder = (int) $min->format('i') % 5;
    if ($remainder !== 0) {
        $min->addMinutes(5 - $remainder);
    }

    postOrder(now()->format('Y-m-d'), $min->format('H:i'))
        ->assertSessionDoesntHaveErrors(['time']);
});

test('accepts a pickup time within the 10-minute grace period (5 minutes short)', function () {
    // 5 minutes short of the 30-minute buffer; backend grace period covers this.
    $time = now()->addMinutes(25)->format('H:i');

    postOrder(now()->format('Y-m-d'), $time)
        ->assertSessionDoesntHaveErrors(['time']);
});

test('accepts any pickup time for a future date', function () {
    // An early-morning time on tomorrow would fail for today — but it's a future date.
    postOrder(now()->addDay()->format('Y-m-d'), '01:00')
        ->assertSessionDoesntHaveErrors(['time']);
});

it('applies the same pickup window to web and API submissions', function (string $clock, string $date, string $time, bool $invalid) {
    $this->travelTo(Carbon::parse($clock));

    foreach ([route('orders.store'), '/api/v1/customer/bookings'] as $url) {
        $response = $this->postJson($url, ['date' => $date, 'time' => $time])
            ->assertUnprocessable();

        if ($invalid) {
            $response->assertJsonValidationErrors(['time']);
        } else {
            $response->assertJsonMissingValidationErrors(['time']);
        }
    }
})->with([
    'inside grace period' => ['2026-12-07 12:01:00', '2026-12-07', '12:25', false],
    'outside grace period' => ['2026-12-07 12:01:00', '2026-12-07', '12:24', true],
    'past time near midnight' => ['2026-12-07 23:55:00', '2026-12-07', '22:30', true],
    'next day before minimum' => ['2026-12-07 23:55:00', '2026-12-08', '00:14', true],
    'next day at minimum' => ['2026-12-07 23:55:00', '2026-12-08', '00:15', false],
    'invalid time format' => ['2026-12-07 12:01:00', '2026-12-07', '25:00', true],
]);

it('applies the website same-day return window to native and web bookings', function () {
    $this->travelTo(Carbon::parse('2026-12-07 12:00'));
    $draft = [
        'date' => '2026-12-07', 'time' => '13:00', 'trip_type' => 'round_trip',
        'return_date' => '2026-12-07', 'return_time' => '15:00',
    ];
    foreach ([route('orders.store'), '/api/v1/customer/bookings/native'] as $url) {
        $this->postJson($url, $draft)->assertJsonValidationErrors(['return_time']);
        $this->postJson($url, [...$draft, 'return_time' => '16:00'])->assertJsonMissingValidationErrors(['return_time']);
    }
});
