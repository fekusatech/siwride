<?php

namespace App\Http\Controllers;

use App\Models\ActivityBooking;
use App\Models\DriverServiceBooking;
use App\Services\CustomerBookingAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CustomerBookingAccessController extends Controller
{
    public function show(string $kind, string $bookingCode): Response
    {
        return Inertia::render('customer/booking-access', ['kind' => $kind, 'bookingCode' => $bookingCode]);
    }

    public function store(Request $request, string $kind, string $bookingCode, CustomerBookingAccess $access): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $booking = $access->find($kind, $bookingCode);
        $customer = $request->user('customer');

        if ($booking === null || strcasecmp(trim($booking->customer_email), trim($validated['email'])) !== 0
            || ($customer !== null && (int) $booking->customer_id !== (int) $customer->id)) {
            throw ValidationException::withMessages(['email' => 'The booking code and email do not match.']);
        }

        $access->grant($request, $booking);

        $route = match (true) {
            $booking instanceof ActivityBooking => 'activities.booking.detail',
            $booking instanceof DriverServiceBooking => 'driver-services.booking.detail',
            default => 'booking.show',
        };

        return to_route($route, $booking->booking_code);
    }
}
