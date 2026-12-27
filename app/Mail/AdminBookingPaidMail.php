<?php

namespace App\Mail;

use App\Models\ActivityBooking;
use App\Models\DriverServiceBooking;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminBookingPaidMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public Order|ActivityBooking|DriverServiceBooking $booking) {}

    private function service(): string
    {
        return match (true) {
            $this->booking instanceof ActivityBooking => 'Activity',
            $this->booking instanceof DriverServiceBooking => 'Driver Service',
            $this->booking->trip_type === 'sharing_ride' => 'Ride Sharing',
            $this->booking->trip_type === 'round_trip' => 'Round Trip',
            default => 'Airport Transfer',
        };
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "[Siwride] New Paid Booking - {$this->service()} - {$this->booking->booking_code}");
    }

    public function content(): Content
    {
        $booking = $this->booking;
        $return = $booking instanceof Order && $booking->trip_type === 'round_trip' ? $booking->linkedOrder : null;

        return new Content(view: 'emails.admin-booking-paid', with: [
            'service' => $this->service(),
            'returnOrder' => $return,
            'total' => match (true) {
                $booking instanceof Order => bcadd($booking->price, $return?->price ?? '0', 2),
                $booking instanceof ActivityBooking => $booking->total_price,
                default => $booking->total_amount,
            },
            'adminUrl' => match (true) {
                $booking instanceof Order => route('admin.orders.index', ['search' => $booking->booking_code]),
                $booking instanceof ActivityBooking => route('admin.activity-bookings.show', $booking),
                default => route('admin.driver-service-bookings.show', $booking),
            },
        ]);
    }
}
