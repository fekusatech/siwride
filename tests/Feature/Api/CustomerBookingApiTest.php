<?php

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\Models\VehicleCategory;
use App\Services\CustomerOrderPaymentService;
use App\Services\CustomerTransferBookingService;
use App\Services\CustomerTransferPricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

it('returns the customer booking catalog', function () {
    $vehicle = VehicleCategory::query()->create([
        'slug' => 'standard-car',
        'title' => 'Standard Car',
        'passenger_capacity' => 3,
        'luggage_capacity' => 3,
        'base_price' => 200000,
        'price_per_km' => 2000,
        'vehicle_type' => 'economy',
    ]);

    $this->getJson('/api/v1/customer/catalog')
        ->assertSuccessful()
        ->assertJsonPath('data.services.0.key', 'airport_transfer')
        ->assertJsonPath('data.services.0.native_booking', true)
        ->assertJsonPath('data.vehicles.0.id', $vehicle->id)
        ->assertJsonPath('data.vehicles.0.title', 'Standard Car');
});

it('validates customer price estimate coordinates', function () {
    $this->postJson('/api/v1/customer/price-estimates', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'pickup_latitude',
            'pickup_longitude',
            'dropoff_latitude',
            'dropoff_longitude',
        ]);
});

it('returns server calculated prices', function () {
    $this->mock(CustomerTransferPricingService::class)
        ->shouldReceive('estimate')
        ->once()
        ->andReturn([
            'pickup_zone' => 'Airport',
            'dropoff_zone' => 'Seminyak',
            'distance_km' => 12.5,
            'duration_minutes' => 25,
            'prices' => collect([[
                'id' => 1,
                'estimated_price' => 225000.0,
                'price_per_km' => 2000.0,
            ]]),
        ]);

    $this->postJson('/api/v1/customer/price-estimates', [
        'pickup_latitude' => -8.7488,
        'pickup_longitude' => 115.1670,
        'dropoff_latitude' => -8.6894,
        'dropoff_longitude' => 115.1565,
        'passengers' => 2,
    ])->assertSuccessful()
        ->assertJsonPath('data.distance_km', 12.5)
        ->assertJsonPath('data.prices.0.estimated_price', 225000);
});

it('uses the shared transfer estimate in the web response', function () {
    $this->mock(CustomerTransferPricingService::class)
        ->shouldReceive('estimate')
        ->once()
        ->with(-8.7488, 115.167, -8.6894, 115.1565, null, 0)
        ->andReturn([
            'pickup_zone' => 'Airport',
            'dropoff_zone' => 'Seminyak',
            'distance_km' => 12.5,
            'duration_minutes' => 25,
            'prices' => collect([[
                'id' => 1,
                'estimated_price' => 225001.0,
                'price_per_km' => 2000.0,
            ]]),
        ]);

    $query = http_build_query([
        'pickup_latitude' => -8.7488,
        'pickup_longitude' => 115.167,
        'dropoff_latitude' => -8.6894,
        'dropoff_longitude' => 115.1565,
    ]);

    $this->getJson('/booking/estimate-price?'.$query)
        ->assertSuccessful()
        ->assertJsonPath('pickup_zone', 'Airport')
        ->assertJsonPath('duration_minutes', 25)
        ->assertJsonPath('prices.0.estimated_price', 225001);
});

it('creates a customer booking and returns its payment url', function (bool $fromChat) {
    $attribution = [];
    $conversationId = null;
    if ($fromChat) {
        $visitor = bin2hex(random_bytes(32));
        $conversation = ChatConversation::factory()->create(['visitor_token_hash' => hash('sha256', $visitor), 'channel' => 'app', 'customer_id' => null]);
        $message = ChatMessage::factory()->for($conversation, 'conversation')->create(['role' => 'ai', 'meta' => ['links' => [['kind' => 'booking']]]]);
        $this->postJson(route('api.customer.chat.messages.link-click', $message), [], ['X-Chat-Visitor' => $visitor])->assertOk();
        $conversationId = $conversation->id;
        $attribution = ['chat_conversation_id' => $conversationId, 'chat_signature' => hash_hmac('sha256', $conversationId, config('app.key'))];
    }
    Mail::fake();

    $vehicle = VehicleCategory::query()->create([
        'slug' => 'standard-car',
        'title' => 'Standard Car',
        'passenger_capacity' => 3,
        'luggage_capacity' => 3,
        'base_price' => 200000,
        'price_per_km' => 2000,
        'vehicle_type' => 'economy',
    ]);
    $order = Order::factory()->create([
        'booking_code' => 'SWABC123',
        'customer_email' => 'guest@example.com',
        'vehicle_category_id' => $vehicle->id,
        'date' => now()->addDay()->toDateString(),
    ]);

    $this->mock(CustomerTransferBookingService::class)
        ->shouldReceive('create')
        ->withArgs(fn (array $data): bool => $data['chat_conversation_id'] === $conversationId)
        ->once()
        ->andReturn($order);
    $this->mock(CustomerOrderPaymentService::class)
        ->shouldReceive('createInvoice')
        ->once()
        ->andReturn('https://checkout.xendit.co/example');

    $this->postJson('/api/v1/customer/bookings', [
        ...$attribution,
        'customer_name' => 'Guest Customer',
        'email' => 'guest@example.com',
        'customer_phone' => '08123456789',
        'pickup_address' => 'Ngurah Rai International Airport',
        'pickup_latitude' => -8.7488,
        'pickup_longitude' => 115.1670,
        'dropoff_address' => 'Seminyak, Bali',
        'dropoff_latitude' => -8.6894,
        'dropoff_longitude' => 115.1565,
        'date' => now()->addDay()->toDateString(),
        'time' => '10:30',
        'passengers' => 2,
        'vehicle_category_id' => $vehicle->id,
        'trip_type' => 'one_way',
    ])->assertCreated()
        ->assertJsonPath('data.booking_code', 'SWABC123')
        ->assertJsonPath('payment_url', 'https://checkout.xendit.co/example');
})->with([false, true]);

it('requires the booking email when tracking', function () {
    Order::factory()->create([
        'booking_code' => 'SWABC123',
        'customer_email' => 'owner@example.com',
        'is_return_trip' => false,
    ]);

    $this->postJson('/api/v1/customer/bookings/track', [
        'booking_code' => 'SWABC123',
        'email' => 'other@example.com',
    ])->assertNotFound();

    $this->postJson('/api/v1/customer/bookings/track', [
        'booking_code' => 'SWABC123',
        'email' => 'owner@example.com',
    ])->assertSuccessful()
        ->assertJsonPath('data.booking_code', 'SWABC123');
});

it('issues a signed PDF ticket only to the booking owner', function () {
    $order = Order::factory()->create(['customer_email' => 'ticket@example.com']);
    $path = '/api/v1/customer/bookings/'.$order->booking_code.'/ticket';
    $this->postJson($path, ['email' => 'other@example.com'])->assertNotFound();
    $url = $this->postJson($path, ['email' => 'ticket@example.com'])->assertOk()->json('data.url');

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->travel(6)->minutes();
    $this->get($url)->assertForbidden();
});

it('exposes public content without exposing credentials', function () {
    Setting::setValue('recaptcha_secret_key', 'private-value');
    Setting::setValue('terms_content', '<h4>Terms</h4><p>Booking policy</p>');

    $this->getJson('/api/v1/customer/content')->assertOk()
        ->assertJsonPath('data.terms_content', "Terms\n\nBooking policy")
        ->assertJsonMissingPath('data.recaptcha_secret_key');
});

it('resets the customer password once through the native API and revokes existing tokens', function () {
    $customer = Customer::factory()->create();
    $customer->createToken('customer_app');
    $token = Str::random(64);
    DB::table('customer_password_reset_tokens')->insert([
        'email' => $customer->email,
        'token' => Hash::make($token),
        'created_at' => now(),
    ]);
    $payload = [
        'email' => $customer->email,
        'token' => $token,
        'password' => 'new-test-password',
        'password_confirmation' => 'new-test-password',
    ];

    $this->postJson('/api/v1/customer/auth/reset-password', $payload)->assertNoContent();
    expect(Hash::check('new-test-password', $customer->refresh()->password))->toBeTrue()
        ->and($customer->tokens()->count())->toBe(0);
    $this->postJson('/api/v1/customer/auth/reset-password', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('email');
});
