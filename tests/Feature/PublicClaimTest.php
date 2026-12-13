<?php

use App\Models\Driver;
use App\Models\Order;

it('returns English feedback for public driver claims', function (string $state, string $message) {
    $driver = Driver::factory()->create();
    $otherDriver = Driver::factory()->create();
    $order = Order::factory()->create([
        'driver_id' => $state === 'assigned' ? $otherDriver->id : null,
        'claimed_driver_id' => $state === 'pending' ? $otherDriver->id : null,
    ]);

    $response = $this->from(route('orders.claim.show', $order->booking_code))
        ->post(route('orders.claim.store', $order->booking_code), [
            'nid' => $state === 'invalid' ? 'NOT-A-DRIVER' : $driver->nid,
        ])->assertRedirect(route('orders.claim.show', $order->booking_code));

    if ($state === 'invalid') {
        $response->assertSessionHasErrors(['nid' => $message]);
    } else {
        $response->assertSessionHas($state === 'success' ? 'success' : 'error', $message);
    }
})->with([
    ['invalid', 'The driver code is invalid or could not be found.'],
    ['assigned', 'This order has already been confirmed by an admin.'],
    ['pending', 'This order is awaiting confirmation for another driver.'],
    ['success', 'Claim submitted successfully. Awaiting admin confirmation.'],
]);
