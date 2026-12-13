<?php

use App\Mail\PaymentReminderMail;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\Models\VehicleCategory;
use App\Models\Zone;
use App\Models\ZonePricingRule;
use App\Services\CustomerOrderPaymentService;
use App\Services\GeoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    $this->mock(CustomerOrderPaymentService::class)
        ->shouldReceive('createInvoice')->andReturn('/booking/payment-success');

    $zone = Zone::create([
        'name' => 'Hardening Zone',
        'coordinates' => [
            ['lat' => 0.5, 'lng' => 102.5],
            ['lat' => 0.5, 'lng' => 103.5],
            ['lat' => 1.5, 'lng' => 103.5],
            ['lat' => 1.5, 'lng' => 102.5],
            ['lat' => 0.5, 'lng' => 102.5],
        ],
        'is_active' => true,
    ]);

    $this->category = VehicleCategory::create([
        'title' => 'Hardening Vehicle',
        'slug' => 'hardening-vehicle',
        'vehicle_type' => 'sedan',
        'base_price' => 200000,
        'price_per_km' => 5000,
        'capacity' => 4,
        'luggage_capacity' => 2,
        'is_active' => true,
    ]);

    $this->rule = ZonePricingRule::create([
        'pickup_zone_id' => $zone->id,
        'dropoff_zone_id' => $zone->id,
        'vehicle_category_id' => $this->category->id,
        'minimum_price' => 150000,
        'base_price' => 200000,
        'is_active' => true,
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function hardeningOrderPayload(array $overrides = []): array
{
    return array_merge([
        'customer_name' => 'Jane Traveller',
        'email' => 'jane.traveller@example.com',
        'customer_phone' => '+62 812-3456-7890',
        'pickup_address' => 'Airport',
        'pickup_latitude' => 1.0,
        'pickup_longitude' => 103.0,
        'dropoff_address' => 'Hotel',
        'dropoff_latitude' => 1.05,
        'dropoff_longitude' => 103.05,
        'date' => now()->addDays(3)->toDateString(),
        'time' => '10:00',
        'passengers' => 2,
        'trip_type' => 'one_way',
        'vehicle_category_id' => test()->category->id,
    ], $overrides);
}

function hardeningBasePrice(): float
{
    return (float) test()->rule->calculate(test()->category, GeoService::roadDistanceKm(1.0, 103.0, 1.05, 103.05));
}

/**
 * Unlock a booking the way a guest does: confirm the booking email on the access page.
 */
function verifyBookingAccess(Order $order): void
{
    test()->post(route('booking.access.store', ['kind' => 'order', 'bookingCode' => $order->booking_code]), [
        'email' => $order->customer_email,
    ])->assertSessionHasNoErrors();
}

function makeHardeningOrder(array $attributes = []): Order
{
    return Order::create(array_merge([
        'booking_code' => 'SW'.strtoupper(Str::random(6)),
        'order_number' => 'ORD'.strtoupper(Str::random(6)),
        'customer_name' => 'Jane Traveller',
        'customer_email' => 'jane.traveller@example.com',
        'date' => now()->addDays(3)->toDateString(),
        'time' => '10:00',
        'pickup_address' => 'Airport',
        'dropoff_address' => 'Hotel',
        'passengers' => 1,
        'price' => 250000,
        'status' => 'pending',
        'payment_status' => 'pending',
    ], $attributes));
}

it('prices extras from the server configuration and ignores the client price', function () {
    $this->post(route('orders.store'), hardeningOrderPayload([
        'extra_ids' => ['water'],
        'extras' => [['id' => 'water', 'label' => 'Hacked', 'price' => 1]],
    ]))->assertSessionHasNoErrors();

    $order = Order::sole();

    expect($order->extras)->toBe([['label' => 'Drinking water', 'price' => 20000]])
        ->and((float) $order->price)->toBe(hardeningBasePrice() + 20000);
});

it('ignores extras submitted without an id', function () {
    $this->post(route('orders.store'), hardeningOrderPayload([
        'extras' => [['label' => 'English-speaking driver', 'price' => 0]],
    ]))->assertSessionHasNoErrors();

    expect(Order::sole()->extras)->toBeNull()
        ->and((float) Order::sole()->price)->toBe(hardeningBasePrice());
});

it('rejects unknown extras', function () {
    $this->post(route('orders.store'), hardeningOrderPayload([
        'extra_ids' => ['free_upgrade'],
    ]))->assertSessionHasErrors('extra_ids');

    expect(Order::count())->toBe(0);
});

it('refuses to create an order without a calculable price', function (array $overrides, string $field) {
    $this->post(route('orders.store'), hardeningOrderPayload($overrides))
        ->assertSessionHasErrors($field);

    expect(Order::count())->toBe(0);
})->with([
    'missing coordinates' => [['pickup_latitude' => null, 'pickup_longitude' => null], 'pickup_latitude'],
    'missing vehicle' => [['vehicle_category_id' => null], 'vehicle_category_id'],
]);

it('requires a valid reCAPTCHA token when reCAPTCHA is enabled', function () {
    Setting::setValue('recaptcha_enabled', '1');
    Setting::setValue('recaptcha_site_key', 'site-key');
    Setting::setValue('recaptcha_secret_key', 'secret-key');
    Http::fake(['www.google.com/recaptcha/*' => Http::sequence()
        ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
        ->push(['success' => true])]);

    $this->post(route('orders.store'), hardeningOrderPayload())
        ->assertSessionHasErrors('g-recaptcha-response');
    $this->post(route('orders.store'), hardeningOrderPayload(['g-recaptcha-response' => 'bad']))
        ->assertSessionHasErrors('g-recaptcha-response');
    expect(Order::count())->toBe(0);

    $this->post(route('orders.store'), hardeningOrderPayload(['g-recaptcha-response' => 'good']))
        ->assertSessionHasNoErrors();
    expect(Order::count())->toBe(1);
});

it('requires a valid phone number', function (?string $phone) {
    $this->post(route('orders.store'), hardeningOrderPayload(['customer_phone' => $phone]))
        ->assertSessionHasErrors('customer_phone');
})->with([null, 'call me maybe', '++62 812']);

it('saves an uppercased flight number on the outbound leg only', function () {
    $this->post(route('orders.store'), hardeningOrderPayload([
        'flight_number' => '  ga 404 ',
        'trip_type' => 'round_trip',
        'return_date' => now()->addDays(5)->toDateString(),
        'return_time' => '14:00',
    ]))->assertSessionHasNoErrors();

    expect(Order::where('is_return_trip', false)->sole()->flight_number)->toBe('GA 404')
        ->and(Order::where('is_return_trip', true)->sole()->flight_number)->toBeNull();
});

it('sends the payment reminder email directly (no queue worker runs in production)', function () {
    $this->post(route('orders.store'), hardeningOrderPayload())->assertSessionHasNoErrors();

    Mail::assertSent(PaymentReminderMail::class);
});

it('only lets a signed-in customer search their own bookings and hides the customer name', function () {
    $customer = Customer::factory()->create();
    $order = makeHardeningOrder(['booking_code' => 'SWABC123', 'customer_id' => $customer->id]);
    makeHardeningOrder(['booking_code' => 'SWABC124', 'customer_id' => Customer::factory()->create()->id]);

    $this->getJson(route('booking.search', ['query' => 'SWABC123']))
        ->assertOk()->assertExactJson(['orders' => []]);

    $this->actingAs($customer, 'customer')
        ->getJson(route('booking.search', ['query' => 'SWABC']))
        ->assertOk()
        ->assertJsonCount(1, 'orders')
        ->assertJsonPath('orders.0.booking_code', $order->booking_code)
        ->assertJsonMissingPath('orders.0.customer_name');
});

it('rate limits booking search', function () {
    foreach (range(1, 20) as $attempt) {
        $this->getJson(route('booking.search', ['query' => 'SWNOPE00']))->assertOk();
    }

    $this->getJson(route('booking.search', ['query' => 'SWNOPE00']))->assertTooManyRequests();
});

it('cancels the linked leg when either leg of a round trip is cancelled', function (bool $cancelReturnLeg) {
    $outbound = makeHardeningOrder(['trip_type' => 'round_trip', 'is_return_trip' => false]);
    $return = makeHardeningOrder(['trip_type' => 'round_trip', 'is_return_trip' => true, 'linked_order_id' => $outbound->id]);
    $outbound->update(['linked_order_id' => $return->id]);
    $cancelled = $cancelReturnLeg ? $return : $outbound;

    verifyBookingAccess($cancelled);
    $this->postJson(route('booking.cancel', $cancelled->booking_code))->assertOk();

    expect($outbound->fresh()->status)->toBe('cancelled')
        ->and($return->fresh()->status)->toBe('cancelled');
})->with(['outbound leg' => false, 'return leg' => true]);

it('leaves a linked leg alone when it is no longer cancellable', function () {
    $outbound = makeHardeningOrder(['trip_type' => 'round_trip']);
    $return = makeHardeningOrder(['trip_type' => 'round_trip', 'is_return_trip' => true, 'linked_order_id' => $outbound->id, 'status' => 'confirmed']);
    $outbound->update(['linked_order_id' => $return->id]);

    verifyBookingAccess($outbound);
    $this->postJson(route('booking.cancel', $outbound->booking_code))->assertOk();

    expect($return->fresh()->status)->toBe('confirmed');
});

it('passes route coordinates and the payment provider to the checkout page', function () {
    config(['services.doku.enabled' => true]);

    $this->get(route('booking.checkout', [
        'vehicle_category_id' => $this->category->id,
        'pickup_lat' => '-8.7467',
        'pickup_lng' => '115.1668',
        'dropoff_lat' => '-8.6905',
        'dropoff_lng' => '115.1688',
    ]))->assertInertia(fn ($page) => $page
        ->component('customer/checkout')
        ->where('transfer.pickup_lat', -8.7467)
        ->where('transfer.pickup_lng', 115.1668)
        ->where('transfer.dropoff_lat', -8.6905)
        ->where('transfer.dropoff_lng', 115.1688)
        ->where('paymentProvider', 'doku')
    );

    $this->get(route('booking.checkout'))->assertInertia(fn ($page) => $page
        ->where('transfer.pickup_lat', null)
        ->where('paymentProvider', 'doku')
    );
});

it('rejects out-of-range checkout coordinates', function () {
    $this->get(route('booking.checkout', ['pickup_lat' => 200]))->assertSessionHasErrors('pickup_lat');
});

it('tells the booking detail page which payment provider is active', function () {
    config(['services.doku.enabled' => false]);
    $order = makeHardeningOrder();

    verifyBookingAccess($order);
    $this->get(route('booking.show', $order->booking_code))->assertInertia(fn ($page) => $page
        ->component('customer/booking-detail')
        ->where('paymentProvider', 'xendit')
    );
});
