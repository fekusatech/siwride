<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function general(): Response
    {
        $setting = Setting::values([
            'business_name' => config('app.name', 'Siwride'),
            'logo' => null,
            'recaptcha_enabled' => '0',
            'recaptcha_site_key' => null,
            'recaptcha_secret_key' => null,
            'xendit_enabled' => '0',
            'xendit_secret_key' => null,
            'xendit_public_key' => null,
            'xendit_webhook_token' => null,
            'referral_commission_amount' => '50000',
            'referral_window_days' => '30',
            'dp_percent_default' => '30',
            'platform_commission_percent' => '10',
            'min_withdrawal_amount' => '100000',
            'updated_at' => Setting::query()->max('updated_at'),
        ]);
        $setting['booking_notification_emails'] = Setting::bookingNotificationEmails();

        return Inertia::render('Admin/Settings/General', ['setting' => $setting]);
    }

    public function updateGeneral(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'booking_notification_emails' => Setting::BOOKING_EMAIL_RULES,
            'booking_notification_emails.*' => Setting::BOOKING_EMAIL_RULE,
            'logo' => ['nullable', 'image', 'max:2048'],
            'recaptcha_enabled' => ['required', 'boolean'],
            'recaptcha_site_key' => ['nullable', 'string', 'max:255'],
            'recaptcha_secret_key' => ['nullable', 'string', 'max:255'],
            'xendit_enabled' => ['required', 'boolean'],
            'xendit_secret_key' => ['nullable', 'string', 'max:500'],
            'xendit_public_key' => ['nullable', 'string', 'max:500'],
            'xendit_webhook_token' => ['nullable', 'string', 'max:500'],
            'referral_commission_amount' => ['required', 'numeric', 'min:0'],
            'referral_window_days' => ['required', 'integer', 'min:1'],
            'dp_percent_default' => ['required', 'numeric', 'between:10,100'],
            'platform_commission_percent' => ['required', 'numeric', 'between:0,100'],
            'min_withdrawal_amount' => ['required', 'numeric', 'min:0'],
        ]);

        if ($validated['recaptcha_enabled']) {
            $request->validate([
                'recaptcha_site_key' => ['required', 'string', 'max:255'],
                'recaptcha_secret_key' => ['required', 'string', 'max:255'],
            ]);
        }

        if ($validated['xendit_enabled']) {
            $request->validate([
                'xendit_secret_key' => ['required', 'string', 'max:500'],
            ]);
        }

        Setting::setValue('business_name', $validated['business_name']);
        Setting::setValue('booking_notification_emails', json_encode($validated['booking_notification_emails'], JSON_THROW_ON_ERROR));
        Setting::setValue('recaptcha_enabled', $validated['recaptcha_enabled'] ? '1' : '0');
        Setting::setValue('recaptcha_site_key', $validated['recaptcha_site_key'] ?? '');
        Setting::setValue('recaptcha_secret_key', $validated['recaptcha_secret_key'] ?? '');
        Setting::setValue('xendit_enabled', $validated['xendit_enabled'] ? '1' : '0');
        Setting::setValue('xendit_secret_key', $validated['xendit_secret_key'] ?? '');
        Setting::setValue('xendit_public_key', $validated['xendit_public_key'] ?? '');
        Setting::setValue('xendit_webhook_token', $validated['xendit_webhook_token'] ?? '');
        Setting::setValue('referral_commission_amount', (string) $validated['referral_commission_amount']);
        Setting::setValue('referral_window_days', (string) $validated['referral_window_days']);
        Setting::setValue('dp_percent_default', (string) $validated['dp_percent_default']);
        Setting::setValue('platform_commission_percent', (string) $validated['platform_commission_percent']);
        Setting::setValue('min_withdrawal_amount', (string) $validated['min_withdrawal_amount']);

        $currentLogo = Setting::getValue('logo');
        if ($request->hasFile('logo')) {
            if ($currentLogo && $currentLogo !== '0') {
                Storage::disk('public')->delete($currentLogo);
            }

            $logoPath = $request->file('logo')->store('settings', 'public');

            if ($logoPath === false) {
                return redirect()->back()->with('error', 'Failed to store business logo. Please check directory permissions.');
            }

            Setting::setValue('logo', $logoPath);
            Log::info('New logo stored: '.$logoPath);
        }

        Log::info('Settings updated for business: '.$validated['business_name']);

        return redirect()->back()->with('success', 'Settings updated successfully.');
    }
}
