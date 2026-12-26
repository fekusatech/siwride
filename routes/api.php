<?php

use App\Http\Controllers\ActivityBookingController;
use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Customer\AuthController as CustomerAuthController;
use App\Http\Controllers\Api\Customer\BookingController as CustomerBookingController;
use App\Http\Controllers\Api\Customer\CatalogController as CustomerCatalogController;
use App\Http\Controllers\Api\Customer\LocationController as CustomerLocationController;
use App\Http\Controllers\Api\Customer\PriceEstimateController as CustomerPriceEstimateController;
use App\Http\Controllers\Api\Customer\ProfileController as CustomerProfileController;
use App\Http\Controllers\Api\Customer\PublicContentController;
use App\Http\Controllers\Api\Customer\ServiceCatalogController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\EarningController;
use App\Http\Controllers\Api\HelpController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\TrackingController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Auth\CustomerAuthController as CustomerPasswordController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\DriverServiceBookingController;
use App\Http\Controllers\PublicPromoController;
use App\Http\Controllers\RideSharingController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\LogApiRequest;
use App\Http\Middleware\PreventDuplicateCustomerBooking;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - D'Jali Team Mobile API v1
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Public Routes
    Route::post('/app/check-version', [AppVersionController::class, 'check']);

    Route::prefix('customer')->group(function () {
        Route::prefix('chat')->name('api.customer.chat.')->middleware('throttle:120,1')->group(function () {
            Route::get('config', [ChatController::class, 'config'])->name('config');
            Route::post('messages', [ChatController::class, 'store'])->name('messages.store');
            Route::get('conversations', [ChatController::class, 'index'])->name('conversations.index');
            Route::get('conversations/{conversation}', [ChatController::class, 'show'])->name('conversations.show');
            Route::post('conversations/{conversation}/contact', [ChatController::class, 'contact'])->name('conversations.contact');
            Route::post('conversations/{conversation}/handover', [ChatController::class, 'handover'])->name('conversations.handover');
            Route::post('conversations/{conversation}/close', [ChatController::class, 'close'])->name('conversations.close');
            Route::post('messages/{message}/rating', [ChatController::class, 'rating'])->name('messages.rating');
            Route::post('messages/{message}/link-click', [ChatController::class, 'linkClick'])->name('messages.link-click');
        });

        Route::middleware('throttle:60,1')->group(function () {
            Route::get('/catalog', CustomerCatalogController::class);
            Route::get('/locations', CustomerLocationController::class);
            Route::get('/content', PublicContentController::class);
            Route::get('/promos', [PublicPromoController::class, 'index'])->name('api.customer.promos');
        });

        Route::middleware('throttle:10,1')->group(function () {
            Route::post('/price-estimates', CustomerPriceEstimateController::class);
            Route::post('/bookings', [CustomerBookingController::class, 'store']);
            Route::post('/bookings/native', [CustomerBookingController::class, 'store'])->middleware(PreventDuplicateCustomerBooking::class)->name('api.customer.services.transfer.store');
            Route::post('/bookings/track', [CustomerBookingController::class, 'track']);
            Route::post('/bookings/{bookingCode}/retry-payment', [CustomerBookingController::class, 'retryPayment']);
            Route::post('/bookings/{bookingCode}/retry-native', [CustomerBookingController::class, 'retryPayment'])->name('api.customer.services.transfer.retry');
            Route::post('/bookings/{bookingCode}/cancel', [CustomerBookingController::class, 'cancel']);
            Route::post('/bookings/{bookingCode}/ticket', [CustomerBookingController::class, 'ticket']);

            Route::post('/auth/register', [CustomerAuthController::class, 'register']);
            Route::post('/auth/login', [CustomerAuthController::class, 'login']);
        });

        Route::get('/tickets/{order}', function (Request $request, Order $order, CustomerOrderController $controller) {
            $request->attributes->set('customer_booking', $order);

            return $controller->downloadPdf($request);
        })->middleware(['signed', 'throttle:10,1'])->name('api.customer.ticket.download');

        Route::middleware('throttle:5,1')->group(function () {
            Route::post('/auth/forgot-password', [CustomerPasswordController::class, 'sendResetLinkEmail'])->name('api.customer.password.email');
            Route::post('/auth/reset-password', [CustomerPasswordController::class, 'resetPassword'])->name('api.customer.password.reset');
        });

        Route::prefix('services')->name('api.customer.services.')->group(function () {
            Route::get('/payment-return', fn () => response()->noContent())->name('payment-return');

            Route::middleware('throttle:60,1')->group(function () {
                Route::get('/ride-sharing', [RideSharingController::class, 'index'])->name('ride-sharing.index');
                Route::get('/{service}', [ServiceCatalogController::class, 'index'])
                    ->whereIn('service', ['activities', 'driver-services', 'tours', 'hourly']);
                Route::post('/{service}/{bookingCode}/status', [ServiceCatalogController::class, 'status'])
                    ->whereIn('service', ['activities', 'driver-services', 'ride-sharing']);
            });

            Route::middleware('throttle:10,1')->group(function () {
                Route::post('/ride-sharing/book', [RideSharingController::class, 'store'])->middleware(PreventDuplicateCustomerBooking::class)->name('ride-sharing.store');
                Route::post('/activities/{slug}/quote', [ActivityBookingController::class, 'store'])->name('activities.quote');
                Route::post('/activities/{slug}/book', [ActivityBookingController::class, 'store'])->middleware(PreventDuplicateCustomerBooking::class)->name('activities.store');
                Route::post('/driver-services/{slug}/quote', [DriverServiceBookingController::class, 'store'])->name('driver-services.quote');
                Route::post('/driver-services/{slug}/book', [DriverServiceBookingController::class, 'store'])->middleware(PreventDuplicateCustomerBooking::class)->name('driver-services.store');
                Route::post('/activities/{bookingCode}/retry', [ActivityBookingController::class, 'retryNativePayment'])->name('activities.retry');
                Route::post('/driver-services/{bookingCode}/retry', [DriverServiceBookingController::class, 'retryNativePayment'])->name('driver-services.retry');
            });
        });

        Route::middleware('auth:sanctum-customer')->group(function () {
            Route::post('/auth/logout', [CustomerAuthController::class, 'logout']);
            Route::get('/me', [CustomerAuthController::class, 'me']);
            Route::put('/profile', [CustomerProfileController::class, 'update']);
            Route::get('/orders', [CustomerProfileController::class, 'orders']);
        });
    });

    // Public Auth Routes
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    // Protected Routes
    Route::middleware('auth:sanctum')->group(function () {
        // Test endpoint - remove after debug
        Route::get('/test-auth', function (Request $request) {
            return response()->json([
                'status' => 'success',
                'user' => $request->user(),
            ]);
        });

        // User Profile
        Route::get('/user', function (Request $request) {
            return response()->json([
                'status' => 'success',
                'data' => $request->user(),
            ]);
        });

        Route::put('/user', function (Request $request) {
            $request->validate([
                'firstname' => 'string|max:255',
                'lastname' => 'string|max:255',
                'phone' => 'string|max:50',
            ]);

            $request->user()->update($request->only(['firstname', 'lastname', 'phone']));

            return response()->json([
                'status' => 'success',
                'message' => 'Profile updated successfully.',
                'data' => $request->user(),
            ]);
        });

        Route::post('/user/photo', function (Request $request) {
            $request->validate([
                'photo' => 'required|image|max:2048',
            ]);

            $path = $request->file('photo')->store('profiles', 'public');

            $request->user()->update(['image' => $path]);

            return response()->json([
                'status' => 'success',
                'message' => 'Photo uploaded successfully.',
                'data' => [
                    'image' => $path,
                ],
            ]);
        });

        // Change Password
        Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

        // Driver Features
        Route::get('/driver/dashboard', [DriverController::class, 'dashboard']);
        Route::get('/driver/vehicle', [DriverController::class, 'vehicle']);
        Route::put('/driver/vehicle', [DriverController::class, 'updateVehicle']);
        Route::put('/driver/availability', [DriverController::class, 'updateAvailability']);
        Route::post('/jobs/{id}/complete', [DriverController::class, 'completeJob']);

        // Earnings
        Route::get('/driver/earnings', [EarningController::class, 'index']);

        // Notifications
        Route::get('/driver/notifications', [NotificationController::class, 'index']);
        Route::get('/driver/notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::put('/driver/notifications/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::put('/driver/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::post('/driver/fcm-token', [NotificationController::class, 'registerFcmToken']);
        Route::delete('/driver/fcm-token', [NotificationController::class, 'removeFcmToken']);

        // Help Center
        Route::get('/help/faq', [HelpController::class, 'faq']);
        Route::get('/help/contact', [HelpController::class, 'contactInfo']);
        Route::post('/help/contact', [HelpController::class, 'submitContact']);

        Route::post('/auth/logout', function (Request $request) {
            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Logged out successfully.',
            ]);
        });

        Route::post('/auth/logout-all', function (Request $request) {
            $request->user()->tokens()->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'All tokens revoked.',
            ]);
        });
        // Job Management (Driver/Shared)
        Route::get('/jobs/shared', [JobController::class, 'shared']);
        Route::get('/jobs/my', [JobController::class, 'myRides']);
        Route::get('/jobs/{id}', [JobController::class, 'show']);
        Route::get('/jobs/{id}/history', [JobController::class, 'history']);
        Route::post('/jobs/{id}/take', [JobController::class, 'take']);
        Route::post('/jobs/{id}/claim', [JobController::class, 'claim']);
        Route::post('/jobs/{id}/accept-claim', [JobController::class, 'acceptClaim']);
        Route::post('/jobs/{id}/reject-claim', [JobController::class, 'rejectClaim']);
        Route::patch('/jobs/{id}/status', [JobController::class, 'updateStatus']);
        Route::post('/jobs/{id}/evidence', [JobController::class, 'uploadEvidence']);

        // Tracking (Driver)
        Route::post('/tracking/update', [TrackingController::class, 'update']);

        // Admin Only Routes
        Route::middleware(AdminMiddleware::class)->group(function () {
            // Job Management (Admin)
            Route::get('/jobs', [JobController::class, 'indexAll']);
            Route::post('/jobs', [JobController::class, 'store']);
            Route::post('/jobs/{id}/assign', [JobController::class, 'assign']);

            // Driver Management
            Route::get('/users/pending', [UserController::class, 'indexPending']);
            Route::put('/users/{id}/status', [UserController::class, 'updateStatus']);

            // Tracking (Admin)
            Route::get('/tracking/active', [TrackingController::class, 'indexActive']);

            // Reports
            Route::get('/reports/salary', [ReportController::class, 'salary']);

            // Settings
            Route::get('/settings', [SettingController::class, 'index']);
            Route::put('/settings', [SettingController::class, 'update']);
        });
    });

});

// ─────────────────────────────────────────────
// Xendit Webhooks (Public — no auth, verified by callback token)
// Base URL: https://siwride.com/api/webhooks/xendit/{product}
// ─────────────────────────────────────────────
Route::prefix('webhooks/xendit')->group(function () {
    Route::post('/invoice', [WebhookController::class, 'invoice'])
        ->name('webhooks.xendit.invoice');

    Route::post('/fva', [WebhookController::class, 'fva'])
        ->name('webhooks.xendit.fva');

    Route::post('/disbursement', [WebhookController::class, 'disbursement'])
        ->name('webhooks.xendit.disbursement');

    Route::post('/payout-link', [WebhookController::class, 'payoutLink'])
        ->name('webhooks.xendit.payout-link');

    Route::post('/retail-outlet', [WebhookController::class, 'retailOutlet'])
        ->name('webhooks.xendit.retail-outlet');

    Route::post('/cards', [WebhookController::class, 'cards'])
        ->name('webhooks.xendit.cards');

    Route::post('/direct-debit', [WebhookController::class, 'directDebit'])
        ->name('webhooks.xendit.direct-debit');

    Route::post('/xenplatform', [WebhookController::class, 'xenplatform'])
        ->name('webhooks.xendit.xenplatform');

    Route::post('/reports', [WebhookController::class, 'reports'])
        ->name('webhooks.xendit.reports');

    Route::post('/payment-request', [WebhookController::class, 'paymentRequest'])
        ->name('webhooks.xendit.payment-request');

    Route::post('/payment-method', [WebhookController::class, 'paymentMethod'])
        ->name('webhooks.xendit.payment-method');

    Route::post('/payment-token', [WebhookController::class, 'paymentToken'])
        ->name('webhooks.xendit.payment-token');

    Route::post('/ewallet', [WebhookController::class, 'ewallet'])
        ->name('webhooks.xendit.ewallet');

    Route::post('/recurring-payment', [WebhookController::class, 'recurringPayment'])
        ->name('webhooks.xendit.recurring-payment');

    Route::post('/paylater', [WebhookController::class, 'paylater'])
        ->name('webhooks.xendit.paylater');

    Route::post('/qr-code', [WebhookController::class, 'qrCode'])
        ->name('webhooks.xendit.qr-code');

    Route::post('/payment-session', [WebhookController::class, 'paymentSession'])
        ->name('webhooks.xendit.payment-session');

    Route::post('/bill-payments', [WebhookController::class, 'billPayments'])
        ->name('webhooks.xendit.bill-payments');

    Route::post('/payouts-v3', [WebhookController::class, 'payoutsV3'])
        ->name('webhooks.xendit.payouts-v3');

    Route::post('/payment-request-v3', [WebhookController::class, 'paymentRequestV3'])
        ->name('webhooks.xendit.payment-request-v3');

    // Deprecated — single catch-all endpoint (kept for backward compatibility)
    Route::post('/', [WebhookController::class, 'xendit'])
        ->name('webhooks.xendit');
});

Route::post('/webhooks/doku', [WebhookController::class, 'doku'])->withoutMiddleware(LogApiRequest::class)->name('webhooks.doku');
