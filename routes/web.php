<?php

use App\Http\Controllers\ActivityBookingController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\Auth\PartnerAccountAuthController;
use App\Http\Controllers\Auth\RegisteredDriverController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CustomerVehicleController;
use App\Http\Controllers\Driver\DashboardController as DriverDashboardController;
use App\Http\Controllers\Driver\DriverAuthController;
use App\Http\Controllers\Driver\ProfileController as DriverSelfServiceProfileController;
use App\Http\Controllers\Driver\ServiceBookingController as DriverServiceBookingActionController;
use App\Http\Controllers\Driver\ServiceBookingReassignController as DriverServiceBookingReassignController;
use App\Http\Controllers\Driver\ServiceController as DriverServiceManageController;
use App\Http\Controllers\Driver\WalletController as DriverWalletController;
use App\Http\Controllers\Driver\WithdrawalController;
use App\Http\Controllers\DriverProfileController;
use App\Http\Controllers\DriverServiceBookingController;
use App\Http\Controllers\DriverServiceListController;
use App\Http\Controllers\LocationSearchController;
use App\Http\Controllers\PartnerApplyController;
use App\Http\Controllers\PartnerCorrectionController;
use App\Http\Controllers\PartnerPortalController;
use App\Http\Controllers\PublicClaimController;
use App\Http\Controllers\PublicPartnerController;
use App\Http\Controllers\PublicPromoController;
use App\Http\Controllers\RideSharingController;
use App\Http\Middleware\EnsurePartnerActive;
use App\Models\Activity;
use App\Models\DriverService;
use App\Models\RideSharingCity;
use App\Models\VehicleCategory;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::prefix('chat')->name('chat.')->middleware('throttle:120,1')->group(function () {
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

Route::get('/', function () {
    $vehicleCategories = VehicleCategory::orderBy('id')->get();
    $locations = RideSharingCity::orderBy('name')->get();

    $activities = Activity::where('is_active', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get()
        ->map(fn (Activity $a) => [
            'type' => 'activity',
            'slug' => $a->slug,
            'title' => $a->title,
            'description' => $a->description,
            'image_url' => $a->image_url,
            'price_per_pax' => $a->price_per_pax ? (float) $a->price_per_pax : null,
            'driver_id' => null,
            'url' => "/activities/{$a->slug}",
        ]);

    $driverServices = DriverService::with('driver:id,firstname,lastname,image,slug')
        ->where('status', DriverService::STATUS_APPROVED)
        ->orderByDesc('is_featured')
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get()
        ->map(fn (DriverService $s) => [
            'type' => 'service',
            'slug' => $s->slug,
            'title' => $s->title,
            'description' => $s->description,
            'image_url' => $s->image_url,
            'price_per_pax' => $s->price_per_pax ? (float) $s->price_per_pax : null,
            'driver_id' => $s->driver?->id,
            'driver_slug' => $s->driver?->slug,
            'driver_name' => $s->driver?->name,
            'url' => "/services/{$s->slug}",
        ]);

    return Inertia::render('Welcome', [
        'canRegister' => Features::enabled(Features::registration()),
        'vehicleCategories' => $vehicleCategories,
        'rideSharingLocations' => $locations,
        'services' => $activities->concat($driverServices)->values(),
    ]);
})->name('home');

Route::get('/ride-sharing', [RideSharingController::class, 'index'])->name('ride-sharing');

Route::get('/dokumentasi', function () {
    return view('api-docs');
})->name('api.docs');

Route::inertia('/drive-with-us', 'Public/DriveWithUs')->name('drive-with-us');

Route::get('/become-partner', [PartnerApplyController::class, 'create'])->name('become-partner');
Route::get('/become-partner/register', [PartnerApplyController::class, 'register'])->middleware('auth:partner')->name('partners.register');
Route::post('/become-partner', [PartnerApplyController::class, 'store'])->middleware(['auth:partner', 'throttle:5,1'])->name('partners.apply');
Route::prefix('agent')->name('agent.')->group(function () {
    Route::get('register', [PartnerAccountAuthController::class, 'showRegistration'])->name('register');
    Route::post('register', [PartnerAccountAuthController::class, 'register'])->middleware('throttle:5,1')->name('register.store');
    Route::get('login', [PartnerAccountAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [PartnerAccountAuthController::class, 'login'])->middleware('throttle:5,1')->name('login.store');
    Route::get('forgot-password', [PartnerAccountAuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('forgot-password', [PartnerAccountAuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password', [PartnerAccountAuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('reset-password', [PartnerAccountAuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');
    Route::middleware('auth:partner')->group(function () {
        Route::get('/', [PartnerPortalController::class, 'index'])->name('dashboard');
        Route::get('application', [PartnerPortalController::class, 'application'])->name('application');
        Route::get('application/corrections', [PartnerCorrectionController::class, 'edit'])->name('application.corrections');
        Route::post('application/corrections', [PartnerCorrectionController::class, 'update'])->middleware('throttle:5,1')->name('application.resubmit');
        Route::post('logout', [PartnerAccountAuthController::class, 'logout'])->name('logout');
        Route::get('features/{feature}', [PartnerPortalController::class, 'feature'])->middleware(EnsurePartnerActive::class)->name('feature');
    });
});
Route::get('/partners', [PublicPartnerController::class, 'index'])->name('partners.index');
Route::get('/partners/{partner:slug}', [PublicPartnerController::class, 'show'])->name('partners.show');

Route::get('/driver/register', [RegisteredDriverController::class, 'create'])->name('driver.register');
Route::post('/driver/register', [RegisteredDriverController::class, 'store']);

Route::middleware('guest:driver')->group(function () {
    Route::get('/driver/login', [DriverAuthController::class, 'showLoginForm'])->name('driver.login');
    Route::post('/driver/login', [DriverAuthController::class, 'login']);
});

Route::middleware('auth:driver')->prefix('driver')->name('driver.')->group(function () {
    Route::post('/logout', [DriverAuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DriverDashboardController::class, 'index'])->name('dashboard');
    Route::get('/wallet', [DriverWalletController::class, 'index'])->name('wallet');
    Route::get('/profile', [DriverSelfServiceProfileController::class, 'edit'])->name('profile');
    Route::put('/profile', [DriverSelfServiceProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [DriverSelfServiceProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/service-bookings/{bookingCode}/accept', [DriverServiceBookingActionController::class, 'accept'])->name('service-bookings.accept');
    Route::post('/service-bookings/{bookingCode}/cash-received', [DriverServiceBookingActionController::class, 'cashReceived'])->name('service-bookings.cash-received');
    Route::post('/service-bookings/{bookingCode}/reassign', [DriverServiceBookingReassignController::class, 'request'])->name('service-bookings.reassign');
    Route::post('/withdrawals', [WithdrawalController::class, 'store'])->name('withdrawals.store');
    Route::resource('services', DriverServiceManageController::class)->except(['show', 'destroy']);
});

Route::get('/driver/{slug}', [DriverProfileController::class, 'show'])
    ->name('drivers.profile')
    ->where('slug', '[a-z0-9-]+');

// Route::get('/login', function () {
//     return Inertia::render('Admin/Login');
// })->name('login');

Route::get('/login-admin', function () {
    return Inertia::render('Admin/Login');
})->name('admin.login');

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AppVersionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DriverController;
use App\Http\Controllers\Admin\DriverReferralController;
use App\Http\Controllers\Admin\DriverServiceBookingController as AdminDriverServiceBookingController;
use App\Http\Controllers\Admin\DriverServiceController as AdminDriverServiceController;
use App\Http\Controllers\Admin\DriverWalletController as AdminDriverWalletController;
use App\Http\Controllers\Admin\DriverWithdrawalController;
use App\Http\Controllers\Admin\FrontendSettingController;
use App\Http\Controllers\Admin\GuideController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PartnerController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\VehicleCategoryController;
use App\Http\Controllers\Admin\VehicleController;
use App\Http\Controllers\Admin\ZoneController;
use App\Http\Controllers\Admin\ZonePricingRuleController;
use App\Http\Controllers\Auth\CustomerAuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CustomerBookingAccessController;
use App\Http\Controllers\CustomerOrderController;

Route::get('/c/{booking_code}', [PublicClaimController::class, 'show'])->name('orders.claim.show');
Route::post('/c/{booking_code}', [PublicClaimController::class, 'store'])->name('orders.claim.store');

Route::get('/download-app', [AppDownloadController::class, 'show'])->name('app.download');

Route::inertia('/about', 'customer/about')->name('about');
Route::inertia('/services', 'customer/services')->name('services');
Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog');
Route::inertia('/area-coverage', 'customer/area-coverage')->name('area-coverage');
Route::get('/vehicles', [CustomerVehicleController::class, 'index'])->name('vehicles');
Route::get('/vehicles/{slug}', [CustomerVehicleController::class, 'show'])->name('vehicles.slug');
Route::inertia('/testimonials', 'customer/testimonials')->name('testimonials');
Route::inertia('/faq', 'customer/faq')->name('faq');
Route::get('/promos', [PublicPromoController::class, 'index'])->name('promos');
Route::get('/promos/{code}', [PublicPromoController::class, 'show'])->name('promos.show');
Route::inertia('/terms', 'customer/terms')->name('terms');
Route::inertia('/privacy', 'customer/privacy')->name('privacy');
Route::redirect('/privacy-policy', '/privacy');
// Booking route moved outside auth middleware
Route::inertia('/contact', 'customer/contact')->name('contact');
// Public Customer Booking Routes (No Auth Required)
Route::middleware('guest:customer')->group(function () {
    Route::get('/customer/login', [CustomerAuthController::class, 'showLoginForm'])->name('customer.login');
    Route::post('/customer/login', [CustomerAuthController::class, 'login']);
    Route::get('/customer/register', [CustomerAuthController::class, 'showRegisterForm'])->name('customer.register');
    Route::post('/customer/register', [CustomerAuthController::class, 'register']);
    Route::get('/customer/forgot-password', [CustomerAuthController::class, 'showForgotPasswordForm'])->name('customer.forgot-password');
    Route::post('/customer/forgot-password', [CustomerAuthController::class, 'sendResetLinkEmail']);
    Route::get('/customer/reset-password', [CustomerAuthController::class, 'showResetPasswordForm'])->name('customer.reset-password');
    Route::post('/customer/reset-password', [CustomerAuthController::class, 'resetPassword']);
});

use App\Http\Controllers\Admin\AgencyApplicationController;
use App\Http\Controllers\Admin\DokuSettingController;
use App\Http\Controllers\Admin\LiveChatController;
use App\Http\Controllers\Admin\LiveChatSettingController;
use App\Http\Controllers\Admin\PackTierController;
use App\Http\Controllers\Admin\RideSharing\CityController;
use App\Http\Controllers\Admin\RideSharing\RouteController;
use App\Http\Controllers\Admin\RideSharing\RoutePathController;
use App\Http\Controllers\Admin\RideSharing\RoutePriceController;
use App\Http\Controllers\Admin\RideSharing\ScheduleController;
use App\Http\Controllers\Admin\ServiceReassignmentController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VoucherController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\CustomerProfileController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AuthorizeCustomerBooking;

Route::middleware('auth:customer')->group(function () {
    Route::get('/customer/profile', [CustomerProfileController::class, 'index'])->name('customer.profile');
    Route::put('/customer/profile', [CustomerProfileController::class, 'update'])->name('customer.profile.update');
    Route::post('/customer/logout', [CustomerAuthController::class, 'logout'])->name('customer.logout');
});

Route::get('/locations/search', [LocationSearchController::class, 'search'])->name('locations.search');
Route::get('/locations/geocode', [LocationSearchController::class, 'geocode'])->name('locations.geocode');
Route::get('/activities/{slug}', [ActivityBookingController::class, 'show'])->name('activities.show');
Route::post('/activities/{slug}/book', [ActivityBookingController::class, 'store'])->name('activities.book');
Route::post('/activities/{slug}/validate-voucher', [ActivityBookingController::class, 'validateVoucher'])->name('activities.validate-voucher');
Route::get('/activities/{bookingCode}/booking-success', [ActivityBookingController::class, 'success'])->middleware(AuthorizeCustomerBooking::class.':activity')->name('activities.booking.success');
Route::get('/activities/booking/{bookingCode}', [ActivityBookingController::class, 'bookingDetail'])->middleware(AuthorizeCustomerBooking::class.':activity')->name('activities.booking.detail');

Route::get('/driver-services', [DriverServiceListController::class, 'index'])->name('driver-services.index');
Route::get('/services/{slug}', [DriverServiceBookingController::class, 'show'])->name('driver-services.show');
Route::post('/services/{slug}/book', [DriverServiceBookingController::class, 'store'])->name('driver-services.book');
Route::post('/services/{slug}/validate-voucher', [DriverServiceBookingController::class, 'validateVoucher'])->middleware('throttle:10,1')->name('driver-services.validate-voucher');
Route::get('/services/{bookingCode}/booking-success', [DriverServiceBookingController::class, 'success'])->middleware(AuthorizeCustomerBooking::class.':driver-service')->name('driver-services.booking.success');
Route::get('/services/{bookingCode}/booking-detail', [DriverServiceBookingController::class, 'detail'])->middleware(AuthorizeCustomerBooking::class.':driver-service')->name('driver-services.booking.detail');

Route::get('/booking', [CustomerOrderController::class, 'services'])->name('booking');
Route::get('/booking/airport-transfer', [CustomerOrderController::class, 'index'])->name('booking.airport-transfer');
Route::get('/booking/tour', [CustomerOrderController::class, 'tourIndex'])->name('booking.tour');
Route::get('/tour-packages/{tourPackage:slug}', [CustomerOrderController::class, 'tourShow'])->name('tour-packages.show');
Route::get('/booking/sharing-ride', [RideSharingController::class, 'index'])->name('booking.sharing-ride');
Route::get('/booking/sharing-ride/checkout', [RideSharingController::class, 'checkout'])->name('booking.sharing-ride.checkout');
Route::post('/booking/sharing-ride/orders', [RideSharingController::class, 'store'])->name('booking.sharing-ride.store');
Route::get('/booking/hourly', [CustomerOrderController::class, 'hourlyIndex'])->name('booking.hourly');
Route::get('/booking/checkout', [CustomerOrderController::class, 'checkout'])->name('booking.checkout');
Route::get('/booking/payment-success', [CustomerOrderController::class, 'paymentSuccess'])->middleware(AuthorizeCustomerBooking::class.':order')->name('booking.payment-success');
Route::post('/booking/validate-email', [CustomerOrderController::class, 'validateEmail'])->name('booking.validate-email');
Route::get('/booking/access/{kind}/{bookingCode}', [CustomerBookingAccessController::class, 'show'])
    ->whereIn('kind', ['booking', 'order', 'activity', 'driver-service'])->name('booking.access.show');
Route::post('/booking/access/{kind}/{bookingCode}', [CustomerBookingAccessController::class, 'store'])
    ->whereIn('kind', ['booking', 'order', 'activity', 'driver-service'])->middleware('throttle:5,1')->name('booking.access.store');
Route::get('/booking/search', [CustomerOrderController::class, 'searchBookings'])->middleware('throttle:20,1')->name('booking.search');
Route::get('/booking/track', [CustomerOrderController::class, 'trackBooking'])->middleware('throttle:20,1')->name('booking.track');
Route::post('/orders', [CustomerOrderController::class, 'store'])->middleware('throttle:20,1')->name('orders.store');
Route::get('/booking/estimate-price', [CustomerOrderController::class, 'estimatePrice'])->name('booking.estimate-price');
Route::get('/booking/success', [CustomerOrderController::class, 'success'])->name('booking.success');
Route::post('/booking/{booking_code}/cancel', [CustomerOrderController::class, 'cancelOrder'])->middleware(['throttle:20,1', AuthorizeCustomerBooking::class.':order'])->name('booking.cancel');
Route::post('/booking/{booking_code}/retry-payment', [CustomerOrderController::class, 'retryPayment'])->middleware(['throttle:20,1', AuthorizeCustomerBooking::class.':order'])->name('booking.retry-payment');
Route::get('/booking/{booking_code}/download-pdf', [CustomerOrderController::class, 'downloadPdf'])->middleware(AuthorizeCustomerBooking::class.':order')->name('booking.download-pdf');
Route::get('/booking/{booking_code}', [CustomerOrderController::class, 'show'])->middleware(AuthorizeCustomerBooking::class.':booking')->name('booking.show');

Route::middleware(['auth', AdminMiddleware::class])->group(function () {
    Route::prefix('admin/live-chat')->name('admin.live-chat.')->group(function () {
        Route::get('/', [LiveChatController::class, 'index'])->name('index');
        Route::get('usage', [LiveChatController::class, 'usage'])->name('usage');
        Route::get('settings', [LiveChatSettingController::class, 'edit'])->name('settings.edit');
        Route::post('settings/test', [LiveChatSettingController::class, 'testProvider'])->middleware('throttle:5,1')->name('settings.test');
        Route::put('settings', [LiveChatSettingController::class, 'update'])->name('settings.update');
        Route::get('knowledge-preview', [LiveChatSettingController::class, 'knowledge'])->name('knowledge-preview');
        Route::post('purge', [LiveChatSettingController::class, 'purge'])->name('purge');
        Route::post('messages/{message}/flag', [LiveChatController::class, 'flag'])->name('flag');
        Route::get('{conversation}', [LiveChatController::class, 'show'])->name('show');
        Route::post('{conversation}/take-over', [LiveChatController::class, 'takeOver'])->name('take-over');
        Route::post('{conversation}/messages', [LiveChatController::class, 'store'])->name('messages');
        Route::post('{conversation}/return-to-ai', [LiveChatController::class, 'returnToAi'])->name('return-to-ai');
        Route::post('{conversation}/close', [LiveChatController::class, 'close'])->name('close');
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('admin/profile', [ProfileController::class, 'edit'])->name('admin.profile');
    Route::put('admin/profile', [ProfileController::class, 'update'])->name('admin.profile.update');
    Route::put('admin/profile/password', [ProfileController::class, 'updatePassword'])->name('admin.profile.password');

    Route::get('admin/orders/calendar', [OrderController::class, 'calendar'])->name('admin.orders.calendar');
    Route::get('admin/orders/import', [OrderController::class, 'importPage'])->name('admin.orders.import');
    Route::post('admin/orders/import', [OrderController::class, 'import'])->name('admin.orders.import.store');
    Route::get('admin/orders/import/template', [OrderController::class, 'downloadTemplate'])->name('admin.orders.import.template');
    Route::post('admin/orders/distance', [OrderController::class, 'distanceApi'])->name('admin.orders.distance');
    Route::post('admin/orders/{order}/share', [OrderController::class, 'share'])->name('admin.orders.share');
    Route::patch('admin/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('admin.orders.status');
    Route::post('admin/orders/{order}/accept-claim', [OrderController::class, 'acceptClaim'])->name('admin.orders.accept-claim');
    Route::post('admin/orders/{order}/reject-claim', [OrderController::class, 'rejectClaim'])->name('admin.orders.reject-claim');
    Route::post('admin/orders/{order}/resend-wa', [OrderController::class, 'resendWaToDriver'])->name('admin.orders.resend-wa');
    Route::post('admin/orders/{order}/take', [OrderController::class, 'take'])->name('admin.orders.take');
    Route::resource('admin/orders', OrderController::class)->names('admin.orders');

    Route::post('admin/drivers/{driver}/sync-user', [DriverController::class, 'syncUser'])->name('admin.drivers.sync-user');
    Route::resource('admin/drivers', DriverController::class)->names('admin.drivers');

    Route::get('admin/agency-applications', [AgencyApplicationController::class, 'index'])->name('admin.agency-applications.index');
    Route::get('admin/agency-applications/{partner}', [AgencyApplicationController::class, 'show'])->name('admin.agency-applications.show');
    Route::patch('admin/agency-applications/{partner}/request-changes', [AgencyApplicationController::class, 'requestChanges'])->name('admin.agency-applications.request-changes');
    Route::post('admin/agency-applications/{partner}/notes', [AgencyApplicationController::class, 'note'])->name('admin.agency-applications.notes');
    Route::post('admin/agency-applications/{partner}/notifications/{review}/retry', [AgencyApplicationController::class, 'retry'])->middleware('throttle:5,1')->name('admin.agency-applications.retry');
    Route::get('admin/partners/{partner}/documents/{document}', [PartnerController::class, 'document'])->name('admin.partners.document');
    Route::patch('admin/partners/{partner}/approve', [PartnerController::class, 'approve'])->name('admin.partners.approve');
    Route::patch('admin/partners/{partner}/reject', [PartnerController::class, 'reject'])->name('admin.partners.reject');
    Route::resource('admin/partners', PartnerController::class)->except(['create', 'show'])->names('admin.partners');

    Route::resource('admin/vehicles', VehicleController::class)->names('admin.vehicles');
    Route::resource('admin/vehicle-categories', VehicleCategoryController::class)->names('admin.vehicle-categories');
    Route::resource('admin/app-versions', AppVersionController::class)->names('admin.app-versions');

    Route::resource('admin/activities', ActivityController::class)->names('admin.activities');
    Route::patch('admin/activity-bookings/{activityBooking}/status', [App\Http\Controllers\Admin\ActivityBookingController::class, 'updateStatus'])->name('admin.activity-bookings.update-status');
    Route::resource('admin/activity-bookings', App\Http\Controllers\Admin\ActivityBookingController::class)->only(['index', 'show'])->names('admin.activity-bookings');

    Route::patch('admin/driver-services/{driverService}/status', [AdminDriverServiceController::class, 'updateStatus'])->name('admin.driver-services.update-status');
    Route::resource('admin/driver-services', AdminDriverServiceController::class)->only(['index', 'show'])->names('admin.driver-services');

    Route::patch('admin/driver-service-bookings/{driverServiceBooking}/status', [AdminDriverServiceBookingController::class, 'updateStatus'])->name('admin.driver-service-bookings.update-status');
    Route::resource('admin/driver-service-bookings', AdminDriverServiceBookingController::class)->only(['index', 'show'])->names('admin.driver-service-bookings');

    Route::patch('admin/service-reassignments/{reassignment}/approve', [ServiceReassignmentController::class, 'approve'])->name('admin.service-reassignments.approve');
    Route::patch('admin/service-reassignments/{reassignment}/reject', [ServiceReassignmentController::class, 'reject'])->name('admin.service-reassignments.reject');
    Route::resource('admin/service-reassignments', ServiceReassignmentController::class)->only(['index', 'show'])->names('admin.service-reassignments');

    Route::resource('admin/pack-tiers', PackTierController::class)->except(['create', 'edit', 'show'])->names('admin.pack-tiers');

    Route::patch('admin/promos/{voucher}/toggle', [VoucherController::class, 'toggleActive'])->name('admin.promos.toggle');
    Route::resource('admin/promos', VoucherController::class)->parameters(['promos' => 'voucher'])->names('admin.promos');

    Route::get('admin/withdrawals', [DriverWithdrawalController::class, 'index'])->name('admin.withdrawals.index');
    Route::patch('admin/withdrawals/{withdrawal}/approve', [DriverWithdrawalController::class, 'approve'])->name('admin.withdrawals.approve');
    Route::patch('admin/withdrawals/{withdrawal}/reject', [DriverWithdrawalController::class, 'reject'])->name('admin.withdrawals.reject');
    Route::patch('admin/withdrawals/{withdrawal}/mark-paid', [DriverWithdrawalController::class, 'markPaid'])->name('admin.withdrawals.mark-paid');

    Route::get('admin/driver-wallets/{user}', [AdminDriverWalletController::class, 'show'])->name('admin.driver-wallets.show');
    Route::post('admin/driver-wallets/{user}/adjustment', [AdminDriverWalletController::class, 'storeAdjustment'])->name('admin.driver-wallets.adjustment');

    Route::patch('admin/driver-referrals/{driverReferral}/mark-paid', [DriverReferralController::class, 'markPaid'])->name('admin.driver-referrals.mark-paid');
    Route::resource('admin/driver-referrals', DriverReferralController::class)->only(['index'])->names('admin.driver-referrals');

    Route::resource('admin/rs-cities', CityController::class)->names('admin.rs-cities');
    Route::resource('admin/rs-routes', RouteController::class)->names('admin.rs-routes');
    Route::put('admin/rs-routes/{rs_route}/paths', [RoutePathController::class, 'updatePaths'])->name('admin.rs-routes.paths.update');
    Route::put('admin/rs-routes/{rs_route}/prices', [RoutePriceController::class, 'updatePrices'])->name('admin.rs-routes.prices.update');
    Route::post('admin/rs-schedules', [ScheduleController::class, 'store'])->name('admin.rs-schedules.store');
    Route::put('admin/rs-schedules/{rs_schedule}', [ScheduleController::class, 'update'])->name('admin.rs-schedules.update');
    Route::delete('admin/rs-schedules/{rs_schedule}', [ScheduleController::class, 'destroy'])->name('admin.rs-schedules.destroy');

    Route::get('admin/guide/zone-pricing', [GuideController::class, 'zonePricing'])->name('admin.guide.zone-pricing');

    Route::get('admin/zones/boundary-suggestions', [ZoneController::class, 'boundarySuggestions'])->name('admin.zones.boundary-suggestions');
    Route::post('admin/zones/validate', [ZoneController::class, 'validatePoint'])->name('admin.zones.validate');
    Route::post('admin/zones/pricing/calculate', [ZonePricingRuleController::class, 'calculate'])->name('admin.zones.pricing.calculate');
    Route::resource('admin/zones/pricing', ZonePricingRuleController::class)->parameters(['pricing' => 'zonePricingRule'])->names('admin.zones.pricing');
    Route::resource('admin/zones', ZoneController::class)->names('admin.zones');

    Route::get('admin/settings/doku', [DokuSettingController::class, 'edit'])->name('admin.settings.doku.edit');
    Route::put('admin/settings/doku', [DokuSettingController::class, 'update'])->name('admin.settings.doku.update');

    Route::get('admin/settings/general', [SettingController::class, 'general'])->name('admin.settings.general');
    Route::post('admin/settings/general', [SettingController::class, 'updateGeneral'])->name('admin.settings.update-general');

    Route::get('admin/settings/frontend', [FrontendSettingController::class, 'edit'])->name('admin.settings.frontend');
    Route::post('admin/settings/frontend', [FrontendSettingController::class, 'update'])->name('admin.settings.frontend.update');

    Route::resource('admin/users', UserController::class)->names('admin.users');

    Route::get('admin/transactions/{transaction}/status', [TransactionController::class, 'status'])->name('admin.transactions.status');
    Route::resource('admin/transactions', TransactionController::class)->only(['index', 'create', 'store', 'show'])->names('admin.transactions');
});

require __DIR__.'/settings.php';

Route::put('/display-currency', [CurrencyController::class, 'update'])->middleware('throttle:30,1')->name('currency.update');
