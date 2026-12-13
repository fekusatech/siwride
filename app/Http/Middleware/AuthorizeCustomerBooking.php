<?php

namespace App\Http\Middleware;

use App\Services\CustomerBookingAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeCustomerBooking
{
    public function __construct(private CustomerBookingAccess $access) {}

    public function handle(Request $request, Closure $next, string $kind): Response
    {
        $code = $request->route('booking_code') ?? $request->route('bookingCode') ?? $request->query('code');
        abort_unless(is_string($code) && strlen($code) <= 64, 404);
        $booking = $this->access->find($kind, $code);
        abort_if($booking === null, 404);

        if ($this->access->allows($request, $booking)) {
            $request->attributes->set('customer_booking', $booking);

            return $next($request);
        }

        if ($request->user('customer') !== null || ! $request->isMethodSafe()) {
            abort(403);
        }

        return to_route('booking.access.show', ['kind' => $kind, 'bookingCode' => $code]);
    }
}
