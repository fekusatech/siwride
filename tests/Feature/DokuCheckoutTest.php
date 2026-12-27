<?php

use App\Mail\AdminBookingPaidMail;
use App\Mail\BookingConfirmedMail;
use App\Models\Activity;
use App\Models\ActivityBooking;
use App\Models\DriverService;
use App\Models\DriverServiceBooking;
use App\Models\DriverWalletTransaction;
use App\Models\Order;
use App\Models\RideSharingCity;
use App\Models\RideSharingRoute;
use App\Models\Setting;
use App\Models\VehicleCategory;
use App\Models\Voucher;
use App\Services\CustomerOrderPaymentService;
use App\Services\CustomerTransferPricingService;
use App\Services\DokuCheckout;
use App\Services\DokuSignature;
use App\Services\WhatsAppService;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    config(['services.doku.enabled' => true, 'services.doku.environment' => 'sandbox', 'services.doku.client_id' => 'test-client', 'services.doku.secret_key' => 'test-secret']);
    Http::fake(['api-sandbox.doku.com/*' => function ($request) {
        return Http::response(['response' => [
            'order' => $request['order'], 'payment' => ['url' => 'https://sandbox.doku.com/checkout/test'],
        ]]);
    }]);
});

function notifyDoku(array $payload, bool $validSignature = true): TestResponse
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');
    $signature = app(DokuSignature::class)->generate('test-client', 'notification-1', $timestamp, '/api/webhooks/doku', $body, 'test-secret');

    return test()->call('POST', '/api/webhooks/doku', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_CLIENT_ID' => 'test-client', 'HTTP_REQUEST_ID' => 'notification-1',
        'HTTP_REQUEST_TIMESTAMP' => $timestamp, 'HTTP_SIGNATURE' => $validSignature ? $signature : 'invalid',
    ], $body);
}

it('creates IDR checkout for each booking type and reuses the same pending attempt', function (string $class) {
    $booking = $class::factory()->create();
    $url = app(DokuCheckout::class)->create($booking, '100000', route('booking'));
    expect($url)->toBe('https://sandbox.doku.com/checkout/test');
    expect(app(DokuCheckout::class)->create($booking, '100000', route('booking')))->toBe($url);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['order']['currency'] === 'IDR' && $request['order']['amount'] === 100000);
    expect($booking->fresh()->payment_method)->toBe('DOKU Checkout');
})->with([Order::class, ActivityBooking::class, DriverServiceBooking::class]);

it('includes both round trip legs in one IDR invoice', function () {
    $return = Order::factory()->create(['price' => 250000, 'is_return_trip' => true]);
    $order = Order::factory()->create(['price' => 300000, 'trip_type' => 'round_trip', 'linked_order_id' => $return->id]);
    app(CustomerOrderPaymentService::class)->createInvoice($order);
    Http::assertSent(fn ($request) => $request['order']['amount'] === 550000);
});

it('does not create another invoice after ambiguous timeout', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api-sandbox.doku.com/*' => Http::failedConnection()]);
    $order = Order::factory()->create();
    expect(fn () => app(DokuCheckout::class)->create($order, '100000', route('booking')))->toThrow(LogicException::class);
    expect(DB::table('doku_payments')->value('status'))->toBe('unknown');
    Http::fake();
    expect(fn () => app(DokuCheckout::class)->create($order, '100000', route('booking')))->toThrow(LogicException::class);
    Http::assertNothingSent();
});

it('rejects fractional IDR and existing invoices without making requests', function () {
    $order = Order::factory()->create(['payment_reference' => 'https://checkout.xendit.co/old']);
    expect(fn () => app(DokuCheckout::class)->create($order, '100.50', route('booking')))->toThrow(LogicException::class);
    expect(fn () => app(DokuCheckout::class)->create($order, '100000', route('booking')))->toThrow(LogicException::class);
    Http::assertNothingSent();
});

it('validates signed IDR webhooks and ignores failed checkout channel attempts', function () {
    $order = Order::factory()->create();
    app(DokuCheckout::class)->create($order, '100000', route('booking'));
    $payload = ['order' => ['invoice_number' => DB::table('doku_payments')->value('invoice_number'), 'amount' => 100000, 'currency' => 'IDR'], 'transaction' => ['status' => 'SUCCESS']];
    notifyDoku($payload, false)->assertForbidden();
    notifyDoku(array_replace_recursive($payload, ['order' => ['amount' => 1]]))->assertUnprocessable();
    notifyDoku(array_replace_recursive($payload, ['order' => ['currency' => 'USD']]))->assertUnprocessable();
    notifyDoku(array_replace_recursive($payload, ['transaction' => ['status' => 'FAILED']]))->assertSuccessful();
    expect($order->fresh()->payment_status)->toBe('pending');
    Mail::assertNothingQueued();
    notifyDoku($payload)->assertSuccessful();
    notifyDoku($payload)->assertSuccessful();
    expect($order->fresh()->payment_status)->toBe('paid')->and($order->fresh()->status)->toBe('confirmed');
    Mail::assertSent(BookingConfirmedMail::class, 1);
    Mail::assertQueued(AdminBookingPaidMail::class, 1);
});

it('accepts late success without reopening a cancelled booking', function () {
    $order = Order::factory()->create();
    app(DokuCheckout::class)->create($order, '100000', route('booking'));
    $order->update(['status' => 'cancelled']);
    notifyDoku(['order' => ['invoice_number' => DB::table('doku_payments')->value('invoice_number'), 'amount' => 100000], 'transaction' => ['status' => 'SUCCESS']])->assertSuccessful();
    expect($order->fresh()->payment_status)->toBe('paid')->and($order->fresh()->status)->toBe('cancelled');
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('routes service and activity web bookings to IDR checkout after voucher discounts', function (string $kind) {
    $this->mock(WhatsAppService::class)->shouldReceive('sendGroupMessage')->zeroOrMoreTimes();
    Setting::setValue('dp_percent_default', '30');
    Setting::setValue('display_exchange_rates', json_encode([
        'date' => now('UTC')->toDateString(), 'rates' => ['IDR' => '1', 'USD' => '0.000050000000', 'GBP' => '0.000040000000'],
    ]));
    $voucher = Voucher::factory()->create(['type' => 'percent', 'value' => 10]);
    $product = $kind === 'activity'
        ? Activity::factory()->create(['price_per_pax' => 150000, 'min_pax' => 1, 'is_active' => true])
        : DriverService::factory()->create(['price_per_pax' => 150000, 'min_pax' => 1, 'status' => 'approved', 'dp_percent' => 30]);
    $route = $kind === 'activity' ? 'activities.book' : 'driver-services.book';
    $this->withSession(['display_currency' => 'GBP'])->withHeader('X-Inertia', 'true')->post(route($route, $product->slug), [
        'booking_date' => now()->addDays(2)->toDateString(), 'pax' => 2,
        'customer_name' => 'Test Customer', 'customer_email' => 'test@example.com',
        'customer_phone' => '+6281234567890', 'voucher_code' => $voucher->code,
    ])->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://sandbox.doku.com/checkout/test');
    Http::assertSent(fn ($request) => $request['order']['amount'] === 81000 && $request['order']['currency'] === 'IDR');
    $booking = $kind === 'activity' ? ActivityBooking::query()->first() : DriverServiceBooking::query()->first();
    expect($booking->display_quote['selected'])->toBe('GBP')
        ->and($booking->display_quote['amount'])->toBe('3.24')
        ->and((float) $booking->remaining_cash)->toBe(189000.0);
})->with(['activity', 'service']);

it('credits a driver deposit once on duplicate success notifications', function () {
    $booking = DriverServiceBooking::factory()->create(['dp_amount' => 81000]);
    app(DokuCheckout::class)->create($booking, '81000', route('booking'));
    $payload = ['order' => ['invoice_number' => DB::table('doku_payments')->value('invoice_number'), 'amount' => 81000], 'transaction' => ['status' => 'SUCCESS']];
    notifyDoku($payload)->assertSuccessful();
    notifyDoku($payload)->assertSuccessful();
    expect($booking->fresh()->payment_status)->toBe('paid');
    Mail::assertQueued(AdminBookingPaidMail::class, 1);
    expect(DriverWalletTransaction::query()->where('booking_code', $booking->booking_code)->count())->toBe(1);
});

it('keeps ambiguous attempts on DOKU when the module is subsequently disabled', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api-sandbox.doku.com/*' => Http::failedConnection()]);
    $order = Order::factory()->create(['price' => 100000]);
    expect(fn () => app(CustomerOrderPaymentService::class)->createInvoice($order))->toThrow(LogicException::class);
    config(['services.doku.enabled' => false]);
    Http::fake();
    expect(fn () => app(CustomerOrderPaymentService::class)->createInvoice($order->fresh()))->toThrow(LogicException::class);
    Http::assertNothingSent();
});

it('rejects mismatched checkout responses without creating another payment', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api-sandbox.doku.com/*' => Http::response(['response' => ['order' => ['invoice_number' => 'wrong', 'amount' => 1], 'payment' => ['url' => 'https://attacker.example/checkout']]])]);
    $order = Order::factory()->create();
    expect(fn () => app(DokuCheckout::class)->create($order, '100000', route('booking')))->toThrow(LogicException::class);
    expect(DB::table('doku_payments')->value('status'))->toBe('unknown');
});

it('quotes native service bookings without writes and confirms their deposit after a webhook', function (string $service) {
    $this->mock(WhatsAppService::class)->shouldReceive('sendGroupMessage')->zeroOrMoreTimes();
    Setting::setValue('dp_percent_default', '30');
    $activity = $service === 'activities';
    $product = $activity
        ? Activity::factory()->create(['price_per_pax' => 100005, 'min_pax' => 1, 'is_active' => true])
        : DriverService::factory()->create(['price_per_pax' => 100005, 'min_pax' => 1, 'status' => 'approved', 'dp_percent' => 30]);
    $model = $activity ? ActivityBooking::class : DriverServiceBooking::class;
    $payload = [
        'booking_date' => now()->addDay()->toDateString(),
        'pax' => 1,
        'customer_name' => 'Native Customer',
        'customer_email' => 'native@example.com',
    ];

    $this->getJson("/api/v1/customer/services/{$service}")->assertOk()->assertJsonPath('data.items.0.slug', $product->slug);

    $path = "/api/v1/customer/services/{$service}/{$product->slug}";
    $this->postJson($path.'/quote', $payload)->assertOk()
        ->assertJsonPath('data.dp_amount', 30002)
        ->assertJsonPath('data.remaining_cash', 70003);
    expect($model::query()->count())->toBe(0);
    Http::assertNothingSent();

    $headers = ['Idempotency-Key' => str_repeat('a', 32)];
    $result = $this->postJson($path.'/book', $payload, $headers)->assertCreated()
        ->assertJsonPath('data.payment_url', 'https://sandbox.doku.com/checkout/test');
    $code = $result->json('data.booking_code');
    $this->postJson($path.'/book', $payload, $headers)->assertCreated()->assertJsonPath('data.booking_code', $code);
    $this->postJson($path.'/book', [...$payload, 'notes' => 'different'], $headers)->assertConflict();
    expect($model::query()->count())->toBe(1);
    Http::assertSentCount(1);
    $status = "/api/v1/customer/services/{$service}/{$code}/status";
    $this->postJson($status, ['email' => 'other@example.com'])->assertNotFound();
    $this->postJson($status, ['email' => $payload['customer_email']])->assertOk()->assertJsonPath('data.payment_status', 'pending');

    $invoice = DB::table('doku_payments')->sole();
    notifyDoku([
        'order' => ['invoice_number' => $invoice->invoice_number, 'amount' => 30002, 'currency' => 'IDR'],
        'transaction' => ['status' => 'SUCCESS'],
    ])->assertOk();
    $this->postJson($status, ['email' => $payload['customer_email']])->assertOk()->assertJsonPath('data.payment_status', 'paid');
    Mail::assertQueued(AdminBookingPaidMail::class, fn ($mail) => $mail->booking->booking_code === $code);
    Http::assertSent(fn ($request) => $request['order']['callback_url'] === route('api.customer.services.payment-return'));
})->with(['activities', 'driver-services']);

it('verifies a checkout notification after DOKU switches environment and secret', function () {
    $order = Order::factory()->create();
    app(DokuCheckout::class)->create($order, '100000', route('booking.show', $order->booking_code));
    $invoice = DB::table('doku_payments')->sole();

    config([
        'services.doku.environment' => 'production',
        'services.doku.client_id' => 'different-client',
        'services.doku.secret_key' => 'different-secret',
    ]);

    notifyDoku([
        'order' => ['invoice_number' => $invoice->invoice_number, 'amount' => 100000, 'currency' => 'IDR'],
        'transaction' => ['status' => 'SUCCESS'],
    ])->assertOk();

    expect($order->refresh()->payment_status)->toBe('paid')
        ->and($invoice->webhook_credential)->not->toBe('test-secret');
});

it('searches and books an active ride sharing schedule from Flutter', function () {
    $vehicle = VehicleCategory::query()->create([
        'slug' => 'shared-car', 'title' => 'Shared Car', 'base_price' => 100000,
        'price_per_km' => 2000, 'vehicle_type' => 'economy',
    ]);
    $route = RideSharingRoute::query()->create(['name' => 'Kuta–Ubud', 'is_active' => true]);
    $pickup = RideSharingCity::query()->create(['name' => 'Kuta', 'address' => 'Kuta address']);
    $dropoff = RideSharingCity::query()->create(['name' => 'Ubud', 'address' => 'Ubud address']);
    $date = now()->addDay();
    $route->paths()->createMany([
        ['city_id' => $pickup->id, 'sequence' => 1],
        ['city_id' => $dropoff->id, 'sequence' => 2],
    ]);
    $schedule = $route->schedules()->create([
        'vehicle_category_id' => $vehicle->id, 'days' => [$date->englishDayOfWeek],
        'departure_times' => [$pickup->id => '09:00', $dropoff->id => '10:00'], 'quota' => 3, 'is_active' => true,
    ]);
    $schedule->prices()->create([
        'route_id' => $route->id, 'from_city_id' => $pickup->id, 'to_city_id' => $dropoff->id,
        'price' => 100000, 'is_active' => true,
    ]);

    $search = [
        'pickup_location_id' => $pickup->id,
        'dropoff_location_id' => $dropoff->id,
        'date' => $date->toDateString(),
    ];
    $this->getJson('/api/v1/customer/services/ride-sharing?'.http_build_query($search))
        ->assertOk()->assertJsonPath('data.routes.0.schedules.0.id', $schedule->id);
    $this->postJson('/api/v1/customer/services/ride-sharing/book', [
        ...$search, 'rs_route_id' => $route->id, 'rs_schedule_id' => $schedule->id,
        'passengers' => 2, 'expected_total' => 200000, 'customer_name' => 'Ride Customer', 'email' => 'ride@example.com',
    ])->assertCreated()->assertJsonPath('data.payment_url', 'https://sandbox.doku.com/checkout/test');
    Http::assertSent(fn ($request) => $request['order']['amount'] === 200000);
    $this->getJson('/api/v1/customer/services/ride-sharing?'.http_build_query($search))
        ->assertOk()->assertJsonPath('data.routes.0.schedules.0.quota', 1);
    $this->postJson('/api/v1/customer/services/ride-sharing/book', [
        ...$search, 'rs_route_id' => $route->id, 'rs_schedule_id' => $schedule->id,
        'passengers' => 2, 'customer_name' => 'Another Customer', 'email' => 'another@example.com',
    ])->assertUnprocessable()->assertJsonValidationErrors('passengers');

    notifyDoku([
        'order' => ['invoice_number' => DB::table('doku_payments')->sole()->invoice_number, 'amount' => 200000],
        'transaction' => ['status' => 'SUCCESS'],
    ])->assertOk();
    Mail::assertQueued(AdminBookingPaidMail::class, fn ($mail) => $mail->booking->trip_type === 'sharing_ride');
});

it('charges trusted transfer extras once per leg through the native payment route', function () {
    $vehicle = VehicleCategory::query()->create([
        'slug' => 'transfer-car', 'title' => 'Transfer Car', 'base_price' => 200000,
        'price_per_km' => 2000, 'vehicle_type' => 'economy',
    ]);
    $estimate = [
        'distance_km' => 12.5, 'prices' => collect([['id' => $vehicle->id, 'estimated_price' => 200000.0]]),
    ];
    $this->mock(CustomerTransferPricingService::class)
        ->shouldReceive('estimate')->once()->andReturn($estimate)
        ->shouldReceive('priceForVehicle')->once()->with($estimate, $vehicle->id)->andReturn(200000.0);
    Setting::setValue('booking_extras', json_encode([
        ['id' => 'water', 'label' => 'Drinking water', 'price' => 20000],
    ]));

    $date = now()->addDay();
    $this->postJson('/api/v1/customer/bookings/native', [
        'customer_name' => 'Transfer Customer', 'email' => 'transfer@example.com',
        'pickup_address' => 'Airport', 'dropoff_address' => 'Hotel',
        'pickup_latitude' => -8.7, 'pickup_longitude' => 115.1,
        'dropoff_latitude' => -8.5, 'dropoff_longitude' => 115.3,
        'date' => $date->toDateString(), 'time' => '10:00',
        'passengers' => 1, 'vehicle_category_id' => $vehicle->id,
        'trip_type' => 'round_trip', 'return_date' => $date->addDay()->toDateString(), 'return_time' => '10:00',
        'expected_total' => 440000, 'extra_ids' => ['water'],
    ])->assertCreated()->assertJsonPath('payment_url', 'https://sandbox.doku.com/checkout/test');

    expect(Order::query()->count())->toBe(2);
    Http::assertSent(fn ($request) => $request['order']['amount'] === 440000);
});

it('checks an expired checkout with DOKU before creating a replacement', function () {
    $order = Order::factory()->create();
    app(DokuCheckout::class)->create($order, '100000', route('booking.show', $order->booking_code));
    $payment = DB::table('doku_payments')->sole();

    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'api-sandbox.doku.com/orders/v1/status/*' => Http::response([
            'order' => ['invoice_number' => $payment->invoice_number, 'amount' => '100000', 'currency' => 'IDR'],
            'transaction' => ['status' => 'EXPIRED'],
        ]),
        'api-sandbox.doku.com/checkout/v1/payment' => fn ($request) => Http::response(['response' => [
            'order' => $request['order'],
            'payment' => ['url' => 'https://sandbox.doku.com/checkout/replacement'],
        ]]),
    ]);
    $this->travel(61)->minutes();
    $this->artisan('doku:reconcile', ['invoice' => $payment->invoice_number])
        ->expectsOutput('DOKU status: EXPIRED')->assertSuccessful();

    expect(DB::table('doku_payments')->where('id', $payment->id)->value('status'))->toBe('expired')
        ->and($order->refresh()->payment_reference)->toBeNull();
    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && str_ends_with($request->url(), '/orders/v1/status/'.$payment->invoice_number));
    app(DokuCheckout::class)->create($order, '100000', route('booking.show', $order->booking_code));
    expect(DB::table('doku_payments')->count())->toBe(2);
});
