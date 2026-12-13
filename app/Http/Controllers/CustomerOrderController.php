<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerOrderRequest;
use App\Mail\PaymentReminderMail;
use App\Models\Activity;
use App\Models\ActivityBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Setting;
use App\Models\TourPackage;
use App\Models\VehicleCategory;
use App\Models\Zone;
use App\Models\ZonePricingRule;
use App\Services\CustomerOrderPaymentService;
use App\Services\DokuConfiguration;
use App\Services\GeoService;
use App\Services\OrderCancellationService;
use App\Services\RecaptchaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CustomerOrderController extends Controller
{
    /**
     * Fallback when the `booking_extras` setting was never saved.
     *
     * ponytail: duplicates the default in HandleInertiaRequests::share(); hoist into one shared constant if they drift.
     *
     * @var array<int, array{id: string, label: string, description: string, price: int}>
     */
    private const DEFAULT_BOOKING_EXTRAS = [
        ['id' => 'english_driver', 'label' => 'English-speaking driver', 'description' => 'A driver with basic English communication ability.', 'price' => 30000],
        ['id' => 'water', 'label' => 'Drinking water', 'description' => 'A bottle of still water (0.5L).', 'price' => 20000],
        ['id' => 'pets', 'label' => 'I am travelling with pets', 'description' => 'Pets must be kept in a carrier. Additional charges may apply.', 'price' => 0],
    ];

    public function __construct(private CustomerOrderPaymentService $payments) {}

    /**
     * Display the service selection page — lets customers choose between
     * Airport Transfer, Tour, Sharing Ride, or Hourly Service.
     */
    public function services(): Response
    {
        $services = Activity::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('customer/booking-services', [
            'services' => $services,
        ]);
    }

    /**
     * Display booking page — shows route form + route info + vehicle categories.
     */
    public function index(Request $request): Response
    {
        $passengers = (int) $request->input('passengers', 1);

        // Filter vehicle categories by passenger capacity
        $vehicleCategories = VehicleCategory::query()
            ->when($passengers > 1, function ($query) use ($passengers) {
                $query->where(function ($q) use ($passengers) {
                    $q->whereNull('passenger_capacity')
                        ->orWhere('passenger_capacity', '>=', $passengers);
                });
            })
            ->orderBy('base_price')
            ->get();

        return Inertia::render('customer/booking', [
            'prefill' => [
                'pickup' => $request->input('pickup', ''),
                'dropoff' => $request->input('dropoff', ''),
                'date' => $request->input('date', ''),
                'time' => $request->input('time', ''),
                'passengers' => $request->input('passengers', '1'),
                'trip_type' => $request->input('trip_type', 'one_way'),
                'return_date' => $request->input('return_date', ''),
                'return_time' => $request->input('return_time', ''),
            ],
            'vehicleCategories' => $vehicleCategories,
            'allVehicleCategories' => VehicleCategory::orderBy('price_per_km')->get(),
        ]);
    }

    /**
     * Display the tour packages listing / booking page.
     */
    public function tourIndex(Request $request): Response
    {
        $search = $request->input('search', '');
        $sort = $request->input('sort', 'sort_order');

        $tours = TourPackage::where('is_active', true)
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereJsonContains('destinations', $search);
                });
            })
            ->when($sort === 'price_asc', fn ($q) => $q->orderBy('price_per_pax', 'asc'))
            ->when($sort === 'price_desc', fn ($q) => $q->orderBy('price_per_pax', 'desc'))
            ->when($sort === 'duration_asc', fn ($q) => $q->orderBy('duration_hours', 'asc'))
            ->when(! in_array($sort, ['price_asc', 'price_desc', 'duration_asc']), fn ($q) => $q->orderBy('sort_order')->orderBy('id'))
            ->get();

        return Inertia::render('customer/booking-tour', [
            'tours' => $tours,
            'filters' => [
                'search' => $search,
                'sort' => $sort,
            ],
        ]);
    }

    /**
     * Display a single tour package detail page.
     */
    public function tourShow(TourPackage $tourPackage): Response
    {
        abort_if(! $tourPackage->is_active, 404);

        return Inertia::render('TourPackage/Show', [
            'tourPackage' => $tourPackage,
        ]);
    }

    /**
     * Display the hourly service booking page.
     */
    public function hourlyIndex(): Response
    {
        $vehicleCategories = VehicleCategory::orderBy('base_price')->get();

        return Inertia::render('customer/booking-hourly', [
            'vehicleCategories' => $vehicleCategories,
        ]);
    }

    /**
     * Display checkout page — multi-step form after vehicle selection.
     *
     * If the logged-in customer has a recent pending order for the same route,
     * redirect them to the booking detail / payment-waiting page instead.
     */
    public function checkout(Request $request): Response|SymfonyResponse
    {
        $coordinates = $request->validate([
            'pickup_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'dropoff_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'dropoff_lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $vehicleCategoryId = $request->input('vehicle_category_id');
        $vehicleCategory = null;

        if ($vehicleCategoryId) {
            $vehicleCategory = VehicleCategory::find($vehicleCategoryId);
        }

        // Check if logged-in customer has a pending unpaid order matching this booking
        $customer = Auth::guard('customer')->user();
        if ($customer) {
            $pickup = $request->input('pickup', '');
            $dropoff = $request->input('dropoff', '');
            $date = $request->input('date', '');

            $pendingOrder = Order::where('customer_id', $customer->id)
                ->where('status', 'pending')
                ->where('payment_status', 'pending')
                ->when($pickup, fn ($q) => $q->where('pickup_address', 'LIKE', '%'.$pickup.'%'))
                ->when($dropoff, fn ($q) => $q->where('dropoff_address', 'LIKE', '%'.$dropoff.'%'))
                ->when($date, fn ($q) => $q->whereDate('date', $date))
                ->when($vehicleCategoryId, fn ($q) => $q->where('vehicle_category_id', $vehicleCategoryId))
                ->where('created_at', '>=', now()->subHours(24))
                ->latest()
                ->first();

            if ($pendingOrder) {
                return redirect()->route('booking.show', $pendingOrder->booking_code);
            }
        }

        return Inertia::render('customer/checkout', [
            'transfer' => [
                'pickup' => $request->input('pickup', ''),
                'dropoff' => $request->input('dropoff', ''),
                'date' => $request->input('date', ''),
                'time' => $request->input('time', ''),
                'passengers' => $request->input('passengers', '1'),
                'trip_type' => $request->input('trip_type', 'one_way'),
                'return_date' => $request->input('return_date', ''),
                'return_time' => $request->input('return_time', ''),
                'pickup_lat' => isset($coordinates['pickup_lat']) ? (float) $coordinates['pickup_lat'] : null,
                'pickup_lng' => isset($coordinates['pickup_lng']) ? (float) $coordinates['pickup_lng'] : null,
                'dropoff_lat' => isset($coordinates['dropoff_lat']) ? (float) $coordinates['dropoff_lat'] : null,
                'dropoff_lng' => isset($coordinates['dropoff_lng']) ? (float) $coordinates['dropoff_lng'] : null,
            ],
            'vehicleCategory' => $vehicleCategory,
            'paymentProvider' => $this->paymentProvider(),
            'customer' => $customer ? [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ] : null,
        ]);
    }

    /**
     * Display payment success page.
     */
    public function paymentSuccess(Request $request): Response
    {
        $bookingCode = $request->input('code', '');
        $order = Order::with(['vehicleCategory'])->where('booking_code', $bookingCode)->first();

        return Inertia::render('customer/payment-success', [
            'booking_code' => $bookingCode,
            'order' => $order ? [
                'booking_code' => $order->booking_code,
                'customer_name' => $order->customer_name,
                'email' => $order->customer_email,
                'pickup_address' => $order->pickup_address,
                'dropoff_address' => $order->dropoff_address,
                'date' => $order->date->format('Y-m-d'),
                'time' => substr($order->time, 0, 5),
                'passengers' => $order->passengers,
                'extras' => $order->extras ?? [],
                'price' => $order->price,
                'payment_method' => $order->payment_method,
                'payment_reference' => $order->payment_reference,
                'payment_status' => $order->payment_status,
                'payment_expiry' => $order->payment_expiry ? Carbon::parse($order->payment_expiry)->format('Y-m-d H:i:s') : null,
                'vehicle_category' => $order->vehicleCategory ? [
                    'title' => $order->vehicleCategory->title,
                    'image_url' => $order->vehicleCategory->image_url,
                    'base_price' => $order->vehicleCategory->base_price,
                ] : null,
            ] : null,
        ]);
    }

    /**
     * Estimate the booking price for a given route (pickup/dropoff lat-lng).
     *
     * Returns the computed price per vehicle category so the booking page
     * can display live prices before the customer submits the form.
     */
    public function estimatePrice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pickup_latitude' => ['required', 'numeric'],
            'pickup_longitude' => ['required', 'numeric'],
            'dropoff_latitude' => ['required', 'numeric'],
            'dropoff_longitude' => ['required', 'numeric'],
        ]);

        $pickupZone = Zone::findContainingPoint((float) $validated['pickup_latitude'], (float) $validated['pickup_longitude']);
        $dropoffZone = Zone::findContainingPoint((float) $validated['dropoff_latitude'], (float) $validated['dropoff_longitude']);

        if (! $pickupZone) {
            return response()->json(['error' => 'The pickup address is outside our service area.'], 422);
        }
        if (! $dropoffZone) {
            return response()->json(['error' => 'The dropoff address is outside our service area.'], 422);
        }

        $pricingRule = ZonePricingRule::active()
            ->where('pickup_zone_id', $pickupZone->id)
            ->where('dropoff_zone_id', $dropoffZone->id)
            ->first();

        if (! $pricingRule) {
            return response()->json(['error' => 'The selected route is outside our service area.'], 422);
        }

        $categories = VehicleCategory::all();

        $exactDistance = GeoService::roadDistanceKm(
            (float) $validated['pickup_latitude'],
            (float) $validated['pickup_longitude'],
            (float) $validated['dropoff_latitude'],
            (float) $validated['dropoff_longitude'],
        );

        $prices = $categories->map(function (VehicleCategory $category) use ($pricingRule, $exactDistance): array {
            $estPrice = (int) round($pricingRule->calculate($category, $exactDistance));

            return [
                'id' => $category->id,
                'estimated_price' => $estPrice,
                'price_per_km' => (float) $category->price_per_km,
            ];
        });

        return response()->json([
            'pickup_zone' => $pickupZone?->name,
            'dropoff_zone' => $dropoffZone?->name,
            'distance_km' => $exactDistance,
            // ponytail: flat 30km/h average-speed heuristic, no real routing/traffic data.
            // Upgrade path: a real routing API's duration estimate if precision matters later.
            'duration_minutes' => (int) round($exactDistance / 30 * 60),
            'prices' => $prices,
        ]);
    }

    /**
     * Validate email availability for booking step 1.
     */
    public function validateEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'create_account' => ['nullable', 'boolean'],
        ]);

        $customer = Customer::where('email', $validated['email'])->first();

        // If trying to create account but email already registered with password
        if ($request->boolean('create_account') && $customer && $customer->password) {
            return response()->json([
                'valid' => false,
                'message' => 'This email is already registered. Please log in to continue booking.',
            ]);
        }

        return response()->json([
            'valid' => true,
            'exists' => (bool) $customer,
            'has_password' => $customer ? (bool) $customer->password : false,
        ]);
    }

    /**
     * Search bookings by booking code for guest tracking.
     */
    public function searchBookings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:50'],
        ]);

        $code = strtoupper(trim(explode('-', $validated['query'])[0]));

        $orders = Order::with(['driver'])
            ->whereRaw('UPPER(booking_code) = ?', [$code])
            ->limit(1)
            ->get();

        return response()->json([
            'orders' => $orders->map(fn ($order) => [
                'booking_code' => $order->booking_code,
                'order_number' => $order->order_number,
                'pickup_address' => $order->pickup_address,
                'dropoff_address' => $order->dropoff_address,
                'date' => $order->date->format('Y-m-d'),
                'status' => $order->status,
                'driver_name' => $order->driver?->name,
            ]),
        ]);
    }

    /**
     * Track a specific booking by its exact booking code.
     */
    public function trackBooking(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $order = Order::with(['driver'])
            ->where('booking_code', strtoupper($validated['code']))
            ->first();

        if (! $order) {
            return response()->json(['message' => 'Booking not found'], 404);
        }

        return response()->json([
            'order' => [
                'booking_code' => $order->booking_code,
                'status' => $order->status,
                'customer_name' => $order->customer_name,
                'pickup_address' => $order->pickup_address,
                'dropoff_address' => $order->dropoff_address,
                'date' => $order->date->format('Y-m-d'),
                'time' => $order->time,
                'driver_name' => $order->driver?->name,
            ],
        ]);
    }

    /**
     * Store a new customer order (from checkout page).
     */
    public function store(StoreCustomerOrderRequest $request, RecaptchaService $recaptchaService): SymfonyResponse
    {
        $recaptchaService->validate($request);

        $validated = $request->validated();
        $extras = $this->resolveExtras($validated['extras'] ?? []);

        // Generate unique booking code (SW + 6 chars)
        $bookingCode = $this->generateUniqueBookingCode();

        // Generate order number (ORD + timestamp + random)
        $orderNumber = 'ORD'.date('Ymd').strtoupper(Str::random(4));

        // Resolve vehicle category
        $vehicleCategory = null;
        if (! empty($validated['vehicle_category_id'])) {
            $vehicleCategory = VehicleCategory::find($validated['vehicle_category_id']);
        }

        // ── Calculate base price for one leg ────────────────────────────────
        $basePrice = 0.0;
        $exactDistance = null;

        if ($vehicleCategory) {
            $pickupLat = isset($validated['pickup_latitude']) ? (float) $validated['pickup_latitude'] : null;
            $pickupLng = isset($validated['pickup_longitude']) ? (float) $validated['pickup_longitude'] : null;
            $dropoffLat = isset($validated['dropoff_latitude']) ? (float) $validated['dropoff_latitude'] : null;
            $dropoffLng = isset($validated['dropoff_longitude']) ? (float) $validated['dropoff_longitude'] : null;

            if ($pickupLat !== null && $pickupLng !== null && $dropoffLat !== null && $dropoffLng !== null) {
                $pickupZone = Zone::findContainingPoint($pickupLat, $pickupLng);
                $dropoffZone = Zone::findContainingPoint($dropoffLat, $dropoffLng);

                if (! $pickupZone) {
                    throw ValidationException::withMessages(['pickup_address' => 'The pickup address is outside our service area.']);
                }
                if (! $dropoffZone) {
                    throw ValidationException::withMessages(['dropoff_address' => 'The dropoff address is outside our service area.']);
                }

                $pricingRule = ZonePricingRule::active()
                    ->where('pickup_zone_id', $pickupZone->id)
                    ->where('dropoff_zone_id', $dropoffZone->id)
                    ->first();

                if (! $pricingRule) {
                    throw ValidationException::withMessages(['pickup_address' => 'The selected route is outside our service area.']);
                }

                $exactDistance = GeoService::roadDistanceKm($pickupLat, $pickupLng, $dropoffLat, $dropoffLng);
                $basePrice = $pricingRule->calculate($vehicleCategory, $exactDistance);
            }
        }

        if ($basePrice <= 0) {
            throw ValidationException::withMessages([
                'pickup_address' => "We couldn't calculate a price for this route. Please re-select your pickup and drop-off.",
            ]);
        }

        // Find existing customer by email
        $customer = Customer::where('email', $validated['email'])->first();

        // If trying to create account but email already registered with password
        if ($request->boolean('create_account') && $customer && $customer->password) {
            throw ValidationException::withMessages([
                'email' => 'This email is already registered. Please log in to continue booking.',
            ]);
        }

        $customerData = [
            'name' => $validated['customer_name'],
            'phone' => $validated['customer_phone'] ?? null,
        ];

        // Hash password if user wants to create an account
        if ($request->boolean('create_account') && isset($validated['password'])) {
            $customerData['password'] = Hash::make($validated['password']);
        }

        if ($customer) {
            $updateData = ['name' => $customerData['name']];

            if (isset($customerData['phone'])) {
                $updateData['phone'] = $customerData['phone'];
            }

            if (! $customer->password && isset($customerData['password'])) {
                $updateData['password'] = $customerData['password'];
            }

            $customer->update($updateData);
        } else {
            $customerData['email'] = $validated['email'];
            $customer = Customer::create($customerData);
        }

        $extrasTotal = (float) array_sum(array_column($extras, 'price'));

        $tripType = $validated['trip_type'] ?? 'one_way';
        $isRoundTrip = $tripType === 'round_trip';

        // One-way total (outbound leg)
        $oneLegTotal = $basePrice + $extrasTotal;
        // Grand total — round-trip doubles both the base price and the extras
        $totalPrice = $isRoundTrip ? ($basePrice * 2 + $extrasTotal * 2) : $oneLegTotal;

        // ── Create outbound order ────────────────────────────────────────────
        $order = Order::create([
            'booking_code' => $bookingCode,
            'order_number' => $orderNumber,
            'customer_id' => $customer->id,
            'customer_name' => $validated['customer_name'],
            'customer_phone' => $validated['customer_phone'] ?? null,
            'customer_email' => $validated['email'],
            'date' => $validated['date'],
            'time' => $validated['time'],
            'pickup_address' => $validated['pickup_address'],
            'pickup_latitude' => $validated['pickup_latitude'] ?? null,
            'pickup_longitude' => $validated['pickup_longitude'] ?? null,
            'dropoff_address' => $validated['dropoff_address'],
            'dropoff_latitude' => $validated['dropoff_latitude'] ?? null,
            'dropoff_longitude' => $validated['dropoff_longitude'] ?? null,
            'distance_km' => $exactDistance,
            'passengers' => $validated['passengers'],
            'notes' => $validated['notes'] ?? null,
            'flight_number' => $validated['flight_number'] ?? null,
            'extras' => $extras ?: null,
            'vehicle_category_id' => $vehicleCategory?->id,
            'price' => $oneLegTotal,
            'parking_gas_fee' => 0,
            'status' => 'pending',
            'is_shared' => true,
            'trip_type' => $tripType,
            'is_return_trip' => false,
        ]);

        // ── Create return order when round-trip ──────────────────────────────
        if ($isRoundTrip) {
            $returnBookingCode = $this->generateUniqueBookingCode();
            $returnOrderNumber = 'ORD'.date('Ymd').strtoupper(Str::random(4));

            $returnOrder = Order::create([
                'booking_code' => $returnBookingCode,
                'order_number' => $returnOrderNumber,
                'customer_id' => $customer->id,
                'customer_name' => $validated['customer_name'],
                'customer_phone' => $validated['customer_phone'] ?? null,
                'customer_email' => $validated['email'],
                // Return trip: date/time from return fields
                'date' => $validated['return_date'],
                'time' => $validated['return_time'],
                // Route is reversed
                'pickup_address' => $validated['dropoff_address'],
                'pickup_latitude' => $validated['dropoff_latitude'] ?? null,
                'pickup_longitude' => $validated['dropoff_longitude'] ?? null,
                'dropoff_address' => $validated['pickup_address'],
                'dropoff_latitude' => $validated['pickup_latitude'] ?? null,
                'dropoff_longitude' => $validated['pickup_longitude'] ?? null,
                'distance_km' => $exactDistance,
                'passengers' => $validated['passengers'],
                'notes' => $validated['notes'] ?? null,
                'extras' => $extras ?: null, // extras are charged on return order too
                'vehicle_category_id' => $vehicleCategory?->id,
                'price' => $oneLegTotal, // return leg price includes extras
                'parking_gas_fee' => 0,
                'status' => 'pending',
                'is_shared' => true,
                'trip_type' => 'round_trip',
                'is_return_trip' => true,
                'linked_order_id' => $order->id,
            ]);

            // Link parent order back to return order
            $order->update(['linked_order_id' => $returnOrder->id]);
        }

        // Auto-login customer if they just created an account
        if ($request->boolean('create_account')) {
            Auth::guard('customer')->login($customer);
        }

        try {
            $redirectUrl = $this->payments->createInvoice($order);

            // Send payment reminder email
            if ($order->customer_email) {
                try {
                    Mail::to($order->customer_email)->send(new PaymentReminderMail($order, $redirectUrl));
                    Log::info("Payment reminder email sent to {$order->customer_email} for order {$order->booking_code}");
                } catch (\Exception $e) {
                    Log::error("Failed to send payment reminder email for order {$order->booking_code}: {$e->getMessage()}");
                }
            }

            // If it returns an Inertia redirect (Inertia::location) for external URLs
            if (str_starts_with($redirectUrl, 'http') && ! str_starts_with($redirectUrl, url('/'))) {
                return inertia()->location($redirectUrl);
            }

            return redirect($redirectUrl);
        } catch (\Exception $e) {
            Log::error("Failed to create payment for order {$order->booking_code}: {$e->getMessage()}");

            // Payment generation failed — redirect to booking detail page so user can retry
            return redirect()->route('booking.show', $order->booking_code)
                ->with('error', "We couldn't open the payment page. Please try again or contact us.");
        }
    }

    /**
     * Display success page after booking (legacy route kept for compatibility).
     */
    public function success(Request $request): Response
    {
        $bookingCode = $request->query('code', '');

        $order = Order::with('customer')->where('booking_code', $bookingCode)->first();

        return Inertia::render('customer/booking-success', [
            'booking_code' => $bookingCode,
            'order' => $order ? [
                'customer_name' => $order->customer_name,
                'email' => $order->customer_email,
                'pickup_address' => $order->pickup_address,
                'dropoff_address' => $order->dropoff_address,
                'date' => $order->date->format('Y-m-d'),
                'time' => substr($order->time, 0, 5),
                'vehicle_type' => $request->query('vehicle', ''),
                'passengers' => $order->passengers,
            ] : null,
        ]);
    }

    /**
     * Cancel an order (customer initiated).
     */
    public function cancelOrder(Request $request, $bookingCode): JsonResponse
    {
        $baseCode = explode('-', $bookingCode)[0];
        $order = Order::where('booking_code', $baseCode)->firstOrFail();

        // Verify the user is the order owner (if authenticated) or it's a guest order
        if ($request->user('customer') && $order->customer_id !== $request->user('customer')->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $cancellationService = new OrderCancellationService;

        // Check if order can be cancelled
        if (! $cancellationService->canBeCancelled($order)) {
            return response()->json([
                'message' => 'This order cannot be cancelled. It may have already been paid or cancelled.',
            ], 422);
        }

        // Cancel the order
        if ($cancellationService->manuallyCancel($order)) {
            return response()->json([
                'message' => 'Order has been cancelled successfully.',
                'order' => [
                    'booking_code' => $order->booking_code,
                    'status' => 'cancelled',
                    'payment_status' => $order->payment_status,
                ],
            ]);
        }

        return response()->json([
            'message' => 'Failed to cancel order.',
        ], 500);
    }

    /**
     * Retry payment for a pending order that failed to generate a Xendit invoice.
     */
    public function retryPayment(string $bookingCode): JsonResponse
    {
        $baseCode = explode('-', $bookingCode)[0];
        $order = Order::where('booking_code', $baseCode)
            ->where('status', 'pending')
            ->where('payment_status', 'pending')
            ->firstOrFail();

        try {
            $redirectUrl = $this->payments->createInvoice($order);

            return response()->json(['payment_url' => $redirectUrl]);
        } catch (\Exception $e) {
            Log::error("Failed to retry payment for order {$order->booking_code}: {$e->getMessage()}");

            return response()->json([
                'message' => "We couldn't open the payment page. Please try again or contact us.",
            ], 422);
        }
    }

    /**
     * Display customer booking details.
     */
    public function show($bookingCode): Response|SymfonyResponse
    {
        // Try full code first, then base code (for compound round-trip URLs)
        $baseCode = explode('-', $bookingCode)[0];

        // Check if this is an activity booking first (try full code, then base)
        $activityBooking = ActivityBooking::with('activity')
            ->where('booking_code', $bookingCode)
            ->orWhere('booking_code', $baseCode)
            ->first();

        if ($activityBooking) {
            return Inertia::render('customer/activity-booking-detail', [
                'booking' => $activityBooking,
            ]);
        }

        // Otherwise, find the order (try full code, then base)
        $order = Order::with(['customer', 'driver', 'vehicleCategory', 'linkedOrder.driver', 'linkedOrder.vehicleCategory'])
            ->where('booking_code', $bookingCode)
            ->orWhere('booking_code', $baseCode)
            ->firstOrFail();

        // If accessed the return trip directly, redirect to the parent outbound trip instead
        if ($order->is_return_trip && $order->linkedOrder) {
            $properUrlCode = $order->linkedOrder->booking_code.'-'.$order->booking_code;

            return redirect()->route('booking.show', $properUrlCode);
        }

        // If it's the parent of a return trip, enforce compound URL structure
        if ($order->trip_type === 'round_trip' && $order->linkedOrder) {
            $expectedCode = $order->booking_code.'-'.$order->linkedOrder->booking_code;
            if ($bookingCode !== $expectedCode) {
                $url = route('booking.show', $expectedCode);
                if (request()->getQueryString()) {
                    $url .= '?'.request()->getQueryString();
                }

                return redirect($url);
            }
        }

        // Automatically cancel order if it's eligible
        $cancellationService = new OrderCancellationService;
        $cancellationService->autoCancelIfEligible($order);

        // Refresh order from database to get updated status, then reload relations
        $order = $order->fresh(['customer', 'driver', 'vehicleCategory', 'linkedOrder.driver', 'linkedOrder.vehicleCategory']);

        return Inertia::render('customer/booking-detail', [
            'order' => $order,
            'paymentProvider' => $this->paymentProvider(),
        ]);
    }

    /**
     * Download booking ticket as PDF.
     */
    public function downloadPdf(string $bookingCode)
    {
        $baseCode = explode('-', $bookingCode)[0];

        $order = Order::with(['vehicleCategory', 'linkedOrder.vehicleCategory'])
            ->where('booking_code', $baseCode)
            ->firstOrFail();

        $pdf = Pdf::loadView('emails.booking-ticket-pdf', [
            'order' => $order,
        ]);

        $pdf->setPaper('a4');

        return $pdf->download("ticket-{$order->booking_code}.pdf");
    }

    /**
     * Resolve submitted extras against the admin-configured `booking_extras`
     * setting so label and price always come from the server.
     *
     * @param  array<int, array{id?: string|null, label?: string|null}>  $submitted
     * @return array<int, array{id: string, label: string, price: float|int}>
     */
    private function resolveExtras(array $submitted): array
    {
        if ($submitted === []) {
            return [];
        }

        $configured = json_decode((string) Setting::getValue('booking_extras', ''), true);
        if (! is_array($configured)) {
            $configured = self::DEFAULT_BOOKING_EXTRAS;
        }

        return array_map(function (array $extra) use ($configured): array {
            $match = collect($configured)->first(fn (array $item): bool => filled($extra['id'] ?? null) && ($item['id'] ?? null) === $extra['id'])
                ?? collect($configured)->first(fn (array $item): bool => filled($extra['label'] ?? null) && ($item['label'] ?? null) === $extra['label']);

            if ($match === null) {
                throw ValidationException::withMessages(['extras' => 'One of the selected extras is no longer available. Please review your extras.']);
            }

            return ['id' => (string) $match['id'], 'label' => (string) $match['label'], 'price' => $match['price'] + 0];
        }, array_values($submitted));
    }

    /**
     * The payment provider customers are sent to for new payments.
     */
    private function paymentProvider(): string
    {
        return app(DokuConfiguration::class)->active()['enabled'] === true ? 'doku' : 'xendit';
    }

    /**
     * Generate unique booking code.
     */
    private function generateUniqueBookingCode(): string
    {
        do {
            $code = 'SW'.strtoupper(Str::random(6));
        } while (Order::where('booking_code', $code)->exists());

        return $code;
    }
}
