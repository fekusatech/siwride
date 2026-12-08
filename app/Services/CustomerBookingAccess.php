<?php

namespace App\Services;

use App\Models\ActivityBooking;
use App\Models\DriverServiceBooking;
use App\Models\Order;
use Illuminate\Http\Request;

class CustomerBookingAccess
{
    public function find(string $kind, string $code): Order|ActivityBooking|DriverServiceBooking|null
    {
        $code = strtoupper(trim($code));
        if (in_array($kind, ['booking', 'activity'], true)) {
            $activity = ActivityBooking::query()->where('booking_code', $code)->first();
            if ($activity !== null || $kind === 'activity') {
                return $activity;
            }
        }

        if ($kind === 'driver-service') {
            return DriverServiceBooking::query()->where('booking_code', $code)->first();
        }

        $order = Order::query()->where('booking_code', $code)->first();
        if ($order !== null || ! str_contains($code, '-')) {
            return $order;
        }

        [$primary, $return] = explode('-', $code, 2);

        return Order::query()->where('booking_code', $primary)
            ->whereHas('linkedOrder', fn ($linked) => $linked->where('booking_code', $return))
            ->first();
    }

    public function allows(Request $request, Order|ActivityBooking|DriverServiceBooking $booking): bool
    {
        $customer = $request->user('customer');
        if ($customer !== null) {
            return (int) $booking->customer_id === (int) $customer->id;
        }

        return $request->session()->get($this->sessionKey($booking)) === $this->fingerprint($booking);
    }

    public function grant(Request $request, Order|ActivityBooking|DriverServiceBooking $booking): void
    {
        if ($request->hasSession()) {
            $request->session()->put($this->sessionKey($booking), $this->fingerprint($booking));

            if ($booking instanceof Order && $booking->linked_order_id && $booking->linkedOrder !== null) {
                $request->session()->put($this->sessionKey($booking->linkedOrder), $this->fingerprint($booking->linkedOrder));
            }
        }
    }

    private function sessionKey(Order|ActivityBooking|DriverServiceBooking $booking): string
    {
        return 'booking_access.'.class_basename($booking).'.'.$booking->getKey();
    }

    private function fingerprint(Order|ActivityBooking|DriverServiceBooking $booking): string
    {
        return hash('sha256', $booking->booking_code.'|'.$booking->customer_email);
    }
}
