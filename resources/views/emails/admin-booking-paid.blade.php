@extends('emails.layout')

@section('content')
    <div style="color: #1e293b; font-size: 15px; line-height: 1.6; overflow-wrap: anywhere;">
        <h2 style="margin: 0; font-size: 21px;">{{ $service }} &middot; {{ $booking->booking_code }}</h2>
        <strong style="color: #15803d;">{{ $booking->remaining_cash > 0 ? 'Deposit received' : 'Paid in full' }}</strong>

        <h3 style="margin-bottom: 4px;">Customer</h3>
        {{ $booking->customer_name }}<br>
        Email: {{ $booking->customer_email }}<br>
        Phone / WhatsApp: {{ $booking->customer_phone ?: 'Not provided' }}

        @if ($booking instanceof \App\Models\Order)
            @foreach (array_filter([$booking, $returnOrder]) as $leg)
                <h3 style="margin-bottom: 4px;">{{ $loop->first ? 'Trip' : 'Return trip - '.$leg->booking_code }}</h3>
                {{ $leg->date->format('d M Y') }} {{ $leg->time }}<br>
                Pickup: {{ $leg->pickup_address }}<br>
                Drop-off: {{ $leg->dropoff_address }}<br>
                Passengers: {{ $leg->passengers }}<br>
                Vehicle: {{ $leg->vehicleCategory?->title ?? 'Not specified' }}
                @if ($leg->flight_number)
                    <br>Flight: {{ $leg->flight_number }}
                @endif
            @endforeach
        @else
            <h3 style="margin-bottom: 4px;">{{ $booking instanceof \App\Models\ActivityBooking ? $booking->activity?->title : $booking->driverService?->title }}</h3>
            {{ $booking->booking_date->format('d M Y') }}<br>
            Participants: {{ $booking->pax }}
        @endif
        @if ($booking->notes)
            <p>Notes: {{ $booking->notes }}</p>
        @endif

        <div style="margin: 20px 0; padding: 16px; background: #f8fafc; border-radius: 8px;">
            <strong>Total: IDR {{ number_format($total, 0, ',', '.') }}</strong><br>
            @if ($booking instanceof \App\Models\Order)
                Paid: IDR {{ number_format($total, 0, ',', '.') }}
            @else
                Deposit paid: IDR {{ number_format($booking->dp_amount, 0, ',', '.') }}<br>
                Remaining cash: IDR {{ number_format($booking->remaining_cash, 0, ',', '.') }}
            @endif
        </div>
        <a href="{{ $adminUrl }}" style="display: inline-block; padding: 12px 22px; border-radius: 8px; background: #dc2626; color: #fff; text-decoration: none; font-weight: bold;">View Booking</a>
    </div>
@endsection
