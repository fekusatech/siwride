<?php

namespace App\Http\Resources\Api\Customer;

use App\Models\ActivityBooking;
use App\Models\DriverServiceBooking;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ActivityBooking|DriverServiceBooking */
class ServiceBookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isActivity = $this->resource instanceof ActivityBooking;
        $service = $isActivity ? $this->activity : $this->driverService;
        $driver = ! $isActivity && $this->status === DriverServiceBooking::STATUS_CONFIRMED
            ? $this->assignedDriver
            : null;

        return [
            'booking_code' => $this->booking_code,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'payment_url' => $this->payment_reference,
            'pickup_address' => $service?->meeting_point ?? '',
            'dropoff_address' => $service?->title ?? '',
            'date' => $this->booking_date?->format('Y-m-d'),
            'passengers' => $this->pax,
            'price' => (float) ($isActivity ? $this->total_price : $this->total_amount),
            'dp_amount' => (float) $this->dp_amount,
            'remaining_cash' => (float) $this->remaining_cash,
            'trip_type' => $isActivity ? 'activity' : 'driver_service',
            'driver' => $driver ? ['name' => $driver->name, 'phone' => $driver->phone] : null,
        ];
    }
}
