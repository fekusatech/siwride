<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\RetryBookingPaymentRequest;
use App\Http\Requests\Api\Customer\StoreBookingRequest;
use App\Http\Requests\Api\Customer\TrackBookingRequest;
use App\Http\Resources\Api\Customer\BookingResource;
use App\Http\Resources\Api\Customer\ServiceBookingResource;
use App\Mail\PaymentReminderMail;
use App\Models\ActivityBooking;
use App\Models\DriverServiceBooking;
use App\Models\Order;
use App\Services\Chat\ChatAttribution;
use App\Services\CustomerOrderPaymentService;
use App\Services\CustomerTransferBookingService;
use App\Services\OrderCancellationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class BookingController extends Controller
{
    public function __construct(
        private CustomerTransferBookingService $bookings,
        private CustomerOrderPaymentService $payments,
        private OrderCancellationService $cancellations,
    ) {}

    public function store(StoreBookingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $customer = $request->user('sanctum-customer');
        if ($customer !== null) {
            abort_unless(strcasecmp($customer->email, $data['email']) === 0, 422, 'Use the email from your signed-in account.');
        }
        if ($customer !== null && $request->routeIs('api.customer.services.transfer.store')) {
            $pending = $this->bookings->pending($customer, $data['pickup_address'], $data['dropoff_address'], $data['date'], (int) $data['vehicle_category_id']);
            if ($pending !== null && ! $this->cancellations->autoCancelIfEligible($pending)) {
                return response()->json([
                    'message' => 'Continue your existing booking.',
                    'data' => (new BookingResource($pending->load(['vehicleCategory', 'driver', 'linkedOrder.vehicleCategory'])))->resolve(),
                    'payment_url' => $pending->payment_reference,
                ], 201);
            }
        }

        $data['chat_conversation_id'] = app(ChatAttribution::class)->resolve($data['chat_conversation_id'] ?? null, $data['chat_signature'] ?? null, 'app');
        $order = $this->bookings->create($data);
        $paymentUrl = null;

        try {
            $paymentUrl = $this->payments->createInvoice($order);
            Mail::to($order->customer_email)->send(new PaymentReminderMail($order, $paymentUrl));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'message' => $paymentUrl
                ? 'Booking created. Continue to payment.'
                : 'Booking created, but payment is temporarily unavailable.',
            'data' => (new BookingResource($order->fresh([
                'vehicleCategory',
                'driver',
                'linkedOrder.vehicleCategory',
            ])))->resolve(),
            'payment_url' => $paymentUrl,
        ], 201);
    }

    public function track(TrackBookingRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $order = $this->ownedOrder(
            $validated['booking_code'],
            $validated['email'],
        );

        if (! $order) {
            $code = strtoupper(trim($validated['booking_code']));
            $email = trim($validated['email']);
            $customer = Auth::guard('sanctum-customer')->user();
            $booking = ActivityBooking::query()->with('activity')
                ->where('booking_code', $code)->where('customer_email', $email)
                ->when($customer !== null, fn ($query) => $query->where('customer_id', $customer->id))->first()
                ?? DriverServiceBooking::query()->with(['driverService', 'assignedDriver'])
                    ->where('booking_code', $code)->where('customer_email', $email)
                    ->when($customer !== null, fn ($query) => $query->where('customer_id', $customer->id))->first();

            if ($booking) {
                return response()->json(['data' => (new ServiceBookingResource($booking))->resolve()]);
            }

            return response()->json(['message' => 'Booking not found.'], 404);
        }

        $this->cancellations->autoCancelIfEligible($order);

        return response()->json([
            'data' => (new BookingResource($order->fresh([
                'vehicleCategory',
                'driver',
                'linkedOrder.vehicleCategory',
            ])))->resolve(),
        ]);
    }

    public function retryPayment(
        RetryBookingPaymentRequest $request,
        string $bookingCode,
    ): JsonResponse {
        $order = $this->ownedOrder($bookingCode, $request->validated('email'));

        if (! $order) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        if ($order->status !== 'pending' || $order->payment_status !== 'pending') {
            return response()->json([
                'message' => 'Payment cannot be created for this booking.',
            ], 422);
        }

        try {
            $paymentUrl = $this->payments->createInvoice($order);
        } catch (\Throwable $exception) {
            Log::error('Customer API payment retry failed.', [
                'booking_code' => $order->booking_code,
                'exception' => $exception,
            ]);

            return response()->json([
                'message' => 'Payment is temporarily unavailable. Please try again.',
            ], 503);
        }

        return response()->json([
            'message' => 'Payment link created.',
            'data' => ['payment_url' => $paymentUrl],
        ]);
    }

    public function cancel(
        RetryBookingPaymentRequest $request,
        string $bookingCode,
    ): JsonResponse {
        $order = $this->ownedOrder($bookingCode, $request->validated('email'));

        if (! $order) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        if (! $this->cancellations->canBeCancelled($order)) {
            return response()->json([
                'message' => 'This booking can no longer be cancelled.',
            ], 422);
        }

        if (! $this->cancellations->manuallyCancel($order)) {
            return response()->json([
                'message' => 'Booking cancellation failed. Please try again.',
            ], 503);
        }

        return response()->json([
            'message' => 'Booking cancelled.',
            'data' => (new BookingResource($order->fresh([
                'vehicleCategory',
                'driver',
                'linkedOrder.vehicleCategory',
            ])))->resolve(),
        ]);
    }

    public function ticket(RetryBookingPaymentRequest $request, string $bookingCode): JsonResponse
    {
        $order = $this->ownedOrder($bookingCode, $request->validated('email'));
        abort_if($order === null, 404);

        return response()->json(['data' => ['url' => URL::temporarySignedRoute(
            'api.customer.ticket.download', now()->addMinutes(5), ['order' => $order->getKey()]
        )]]);
    }

    private function ownedOrder(string $bookingCode, string $email): ?Order
    {
        $customer = Auth::guard('sanctum-customer')->user();
        $code = strtoupper(trim($bookingCode));
        [$primary, $return] = array_pad(explode('-', $code, 2), 2, null);

        return Order::query()
            ->where(function ($orders) use ($code, $primary, $return): void {
                $orders->where('booking_code', $code);
                if ($return !== null) {
                    $orders->orWhere(fn ($pair) => $pair->where('booking_code', $primary)
                        ->whereHas('linkedOrder', fn ($linked) => $linked->where('booking_code', $return)));
                }
            })
            ->where('customer_email', trim($email))
            ->when($customer !== null, fn ($query) => $query->where('customer_id', $customer->id))
            ->where('is_return_trip', false)
            ->first();
    }
}
