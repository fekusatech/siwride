<?php

use App\Mail\AdminBookingPaidMail;
use App\Mail\BookingConfirmedMail;
use App\Models\ActivityBooking;
use App\Models\DriverServiceBooking;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Mail::fake();
    config(['services.xendit.webhook_token' => 'booking-test-token']);
    $this->withHeader('x-callback-token', 'booking-test-token');
});

it('lets admins replace recipients while keeping them out of shared settings', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $this->get(route('admin.settings.general'))->assertInertia(fn (Assert $page) => $page
        ->where('setting.booking_notification_emails', ['info.siwride@gmail.com']));
    $data = [
        'business_name' => 'Siwride', 'recaptcha_enabled' => false, 'xendit_enabled' => false,
        'referral_commission_amount' => 50000, 'referral_window_days' => 30,
        'dp_percent_default' => 30, 'platform_commission_percent' => 10, 'min_withdrawal_amount' => 100000,
    ];
    foreach ([['team@example.com', 'ops@example.com'], ['new@example.com']] as $emails) {
        $this->post(route('admin.settings.update-general'), $data + ['booking_notification_emails' => $emails])->assertSessionHasNoErrors();
        $this->get(route('admin.settings.general'))->assertInertia(fn (Assert $page) => $page
            ->where('setting.booking_notification_emails', $emails)->missing('settings.booking_notification_emails')
            ->missing('settings.xendit_webhook_token')->missing('settings.xendit_secret_key')->missing('settings.recaptcha_secret_key'));
    }

    $this->putJson('/api/v1/settings', ['settings' => ['booking_notification_emails' => ['other@example.com']]])->assertOk();
    $this->getJson('/api/v1/settings')->assertJsonPath('data.booking_notification_emails', ['other@example.com']);
});

it('rejects invalid recipient lists on both admin endpoints', function (array $emails, string $field) {
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $data = ['booking_notification_emails' => $emails];
    $this->postJson(route('admin.settings.update-general'), $data)->assertJsonValidationErrors($field);
    $this->putJson('/api/v1/settings', ['settings' => $data])->assertJsonValidationErrors('settings.'.$field);
    expect(Setting::bookingNotificationEmails())->toBe(['info.siwride@gmail.com']);
})->with([
    [[], 'booking_notification_emails'],
    [['bad'], 'booking_notification_emails.0'],
    [['ops@example.com', 'OPS@example.com'], 'booking_notification_emails.1'],
]);

it('denies non-admin access to recipients', function () {
    $this->actingAs(User::factory()->create(['role' => 'driver']));
    $this->get(route('admin.settings.general'))->assertForbidden();
    $this->post(route('admin.settings.update-general'))->assertForbidden();
    $this->getJson('/api/v1/settings')->assertForbidden();
    $this->putJson('/api/v1/settings')->assertForbidden();
});

it('queues one private notification per address for both legs only after commit', function () {
    $emails = ['ops@example.com', 'team@example.com'];
    Setting::setValue('booking_notification_emails', json_encode($emails));
    $order = Order::factory()->create(['price' => 120000, 'trip_type' => 'round_trip', 'notes' => 'Gate 3']);
    $return = Order::factory()->create(['price' => 100000, 'is_return_trip' => true, 'linked_order_id' => $order->id]);
    $order->update(['linked_order_id' => $return->id]);

    DB::transaction(function () use ($order) {
        $this->postJson(route('webhooks.xendit.invoice'), ['status' => 'PAID', 'external_id' => $order->booking_code.'_123'])->assertOk();
        Mail::assertNothingQueued();
    });
    $this->postJson(route('webhooks.xendit.invoice'), ['status' => 'PAID', 'external_id' => $return->booking_code.'_123'])->assertOk();
    Mail::assertQueued(AdminBookingPaidMail::class, 2);
    foreach ($emails as $email) {
        Mail::assertQueued(AdminBookingPaidMail::class, fn ($mail) => $mail->hasTo($email) && count($mail->to) === 1 && ! $mail->cc && ! $mail->bcc);
    }
    Mail::assertSent(BookingConfirmedMail::class, fn ($mail) => $mail->hasTo($order->customer_email));
    $mail = Mail::queued(AdminBookingPaidMail::class)->first();
    $mail->assertSeeInHtml($return->booking_code)
        ->assertSeeInHtml('IDR 220.000')
        ->assertSeeInHtml('Gate 3')
        ->assertSeeInHtml(route('admin.orders.index', ['search' => $order->booking_code]));
});

it('notifies the default recipient once for each paid customer booking', function (string $type, string $label, string $amount) {
    $booking = $type::factory()->create($type === Order::class ? ['price' => 150000, 'trip_type' => $label === 'Ride Sharing' ? 'sharing_ride' : 'one_way'] : []);
    $payload = ['external_id' => $booking->booking_code.'_123', 'status' => 'PAID'];
    $this->postJson(route('webhooks.xendit.invoice'), $payload)->assertOk();
    $this->postJson(route('webhooks.xendit.invoice'), [...$payload, 'status' => 'FAILED'])->assertOk();
    expect($booking->fresh()->payment_status)->toBe('paid');
    $this->postJson(route('webhooks.xendit.invoice'), $payload)->assertOk();
    Mail::assertQueued(AdminBookingPaidMail::class, 1);
    $mail = Mail::queued(AdminBookingPaidMail::class)->sole();
    expect($mail->hasTo('info.siwride@gmail.com'))->toBeTrue()->and($mail->tries)->toBe(3);
    $mail->assertHasSubject("[Siwride] New Paid Booking - {$label} - {$booking->booking_code}")
        ->assertSeeInHtml($booking->customer_email)->assertSeeInHtml($amount);
    if (! $booking instanceof Order) {
        $mail->assertSeeInHtml('Remaining cash: IDR '.number_format($booking->remaining_cash, 0, ',', '.'))
            ->assertSeeInHtml(route($booking instanceof ActivityBooking ? 'admin.activity-bookings.show' : 'admin.driver-service-bookings.show', $booking));
    }
})->with([
    [Order::class, 'Airport Transfer', 'Paid: IDR 150.000'],
    [Order::class, 'Ride Sharing', 'Paid: IDR 150.000'],
    [ActivityBooking::class, 'Activity', 'Deposit paid: IDR 90.000'],
    [DriverServiceBooking::class, 'Driver Service', 'Deposit paid: IDR 60.000'],
]);

it('skips failed payments and unverified callbacks', function () {
    $order = Order::factory()->create();
    $payload = ['external_id' => $order->booking_code.'_123'];
    foreach (['PENDING', 'EXPIRED', 'FAILED', 'CANCELLED'] as $status) {
        $this->postJson(route('webhooks.xendit.invoice'), $payload + ['status' => $status])->assertOk();
    }
    config(['services.xendit.webhook_token' => null]);
    $this->postJson(route('webhooks.xendit.invoice'), $payload + ['status' => 'PAID'])->assertForbidden();
    Mail::assertNothingQueued();
});

it('discards rolled back notifications and skips closed bookings', function () {
    $order = Order::factory()->create();
    $payload = ['external_id' => $order->booking_code.'_123', 'status' => 'PAID'];
    DB::beginTransaction();
    $this->postJson(route('webhooks.xendit.invoice'), $payload)->assertOk();
    DB::rollBack();
    expect($order->fresh()->payment_status)->toBe('pending');
    $order->update(['status' => 'cancelled']);
    $this->postJson(route('webhooks.xendit.invoice'), $payload)->assertOk();
    Mail::assertNothingQueued();
});

it('keeps the payment and customer confirmation if the admin queue is unavailable', function () {
    $order = Order::factory()->create();
    config(['queue.default' => 'unavailable']);
    Mail::swap(Mail::getFacadeRoot()->manager);
    Exceptions::fake();
    $this->postJson(route('webhooks.xendit.invoice'), ['status' => 'PAID', 'external_id' => $order->booking_code.'_123'])->assertOk();
    expect($order->fresh()->payment_status)->toBe('paid');
    Exceptions::assertReported(fn (InvalidArgumentException $error) => str_contains($error->getMessage(), 'unavailable'));
    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});
