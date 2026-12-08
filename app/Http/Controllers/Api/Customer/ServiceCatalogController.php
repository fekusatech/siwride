<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityBooking;
use App\Models\DriverService;
use App\Models\DriverServiceBooking;
use App\Models\Order;
use App\Models\Setting;
use App\Models\TourPackage;
use App\Models\VehicleCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceCatalogController extends Controller
{
    public function index(string $service): JsonResponse
    {
        $items = match ($service) {
            'activities' => Activity::query()->where('is_active', true)->whereNotNull('price_per_pax')
                ->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Activity $activity): array => $activity->only(['slug', 'title', 'description', 'price_per_pax', 'min_pax', 'max_pax', 'duration_label', 'meeting_point', 'includes', 'excludes', 'image_url'])),
            'driver-services' => DriverService::query()->where('status', DriverService::STATUS_APPROVED)
                ->latest('published_at')->get()
                ->map(fn (DriverService $service): array => $service->only(['slug', 'title', 'description', 'price_per_pax', 'min_pax', 'max_pax', 'duration_label', 'meeting_point', 'includes', 'excludes', 'image_url'])),
            'tours' => TourPackage::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (TourPackage $tour): array => [...$tour->only(['slug', 'description', 'price_per_pax', 'min_pax', 'max_pax', 'duration_hours', 'destinations', 'itinerary', 'includes', 'excludes', 'image_url']), 'title' => $tour->name]),
            'hourly' => VehicleCategory::query()->orderBy('base_price')->get()
                ->map(fn (VehicleCategory $vehicle): array => $vehicle->only(['id', 'title', 'passenger_capacity', 'price_per_hour', 'image_url'])),
        };

        return response()->json([
            'data' => [
                'items' => $items,
                'contact_phone' => Setting::getValue('company_phone'),
            ],
        ]);
    }

    public function status(Request $request, string $service, string $bookingCode): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $model = match ($service) {
            'activities' => ActivityBooking::class,
            'driver-services' => DriverServiceBooking::class,
            'ride-sharing' => Order::class,
        };
        $customer = $request->user('sanctum-customer');
        $query = $model::query()->where('booking_code', strtoupper($bookingCode))
            ->where('customer_email', $validated['email'])
            ->when($customer !== null, fn ($query) => $query->where('customer_id', $customer->id));
        if ($model === Order::class) {
            $query->where('trip_type', 'sharing_ride');
        }

        $booking = $query->firstOrFail();

        return response()->json(['data' => [
            ...$booking->only(['booking_code', 'status', 'payment_status']),
            'payment_url' => $booking->payment_reference,
        ]]);
    }
}
