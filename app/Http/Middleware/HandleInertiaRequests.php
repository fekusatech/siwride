<?php

namespace App\Http\Middleware;

use App\Models\ChatConversation;
use App\Models\Setting;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Models\Zone;
use App\Services\Chat\ChatSettings;
use App\Services\DisplayCurrency;
use App\Services\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $settings = app(SiteSettings::class)->all();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'chatWaitingCount' => fn () => $request->is('admin/*') && $request->user() instanceof User && $request->user()->isAdmin() && app(ChatSettings::class)->get('chat_enabled')
                ? ChatConversation::where('status', 'waiting_human')->count()
                : 0,
            'currency' => app(DisplayCurrency::class)->context($request->session()->get('display_currency', 'IDR')),
            'auth' => [
                'user' => $request->user(),
                'customer' => Auth::guard('customer')->user(),
                'driver' => Auth::guard('driver')->user(),
            ],
            'settings' => [
                ...$settings,
                'updated_at' => Setting::query()->max('updated_at'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'active_zones_bounds' => Zone::getActiveBounds(),
            'vehicleCategories' => VehicleCategory::all(),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'info' => $request->session()->get('info'),
            ],
        ];
    }
}
