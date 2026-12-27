<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        $settings = Setting::all()->pluck('setting_value', 'setting_key');
        $settings['booking_notification_emails'] = Setting::bookingNotificationEmails();

        return response()->json([
            'status' => 'success',
            'data' => $settings,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'settings' => 'required|array',
            'settings.booking_notification_emails' => ['sometimes', ...Setting::BOOKING_EMAIL_RULES],
            'settings.booking_notification_emails.*' => Setting::BOOKING_EMAIL_RULE,
        ]);

        foreach ($request->settings as $key => $value) {
            if ($key === 'booking_notification_emails') {
                $value = json_encode($value, JSON_THROW_ON_ERROR);
            }

            Setting::updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => $value]
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Settings updated successfully.',
        ]);
    }
}
