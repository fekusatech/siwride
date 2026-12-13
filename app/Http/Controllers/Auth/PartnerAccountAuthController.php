<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\PartnerAccountAuthRequest;
use App\Models\Partner;
use App\Models\PartnerAccount;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PartnerAccountAuthController extends Controller
{
    public function showRegistration(Request $request): Response|RedirectResponse
    {
        return $this->view($request, 'register');
    }

    public function showLogin(Request $request): Response|RedirectResponse
    {
        return $this->view($request, 'login');
    }

    public function showForgotPassword(Request $request): Response|RedirectResponse
    {
        return $this->view($request, 'forgot');
    }

    public function showResetPassword(Request $request): Response|RedirectResponse
    {
        return $this->view($request, 'reset');
    }

    private function view(Request $request, string $mode): Response|RedirectResponse
    {
        if (Auth::guard('partner')->check()) {
            return redirect()->route('agent.dashboard');
        }

        return Inertia::render('Public/PartnerAccount', [
            'mode' => $mode,
            'email' => is_string($request->query('email')) ? $request->query('email') : '',
            'token' => is_string($request->query('token')) ? $request->query('token') : '',
            'status' => $request->session()->get('status'),
            'passwordRequirements' => [
                ...Arr::only(PasswordRule::default()->appliedRules(), ['min', 'max', 'mixedCase', 'letters', 'numbers', 'symbols']),
                'maxBytes' => config('hashing.driver', 'bcrypt') === 'bcrypt' ? 72 : null,
            ],
        ]);
    }

    public function register(PartnerAccountAuthRequest $request): RedirectResponse
    {
        try {
            $account = PartnerAccount::create($request->safe()->only(['name', 'email', 'password']));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email sudah terdaftar. Silakan masuk.']);
        }
        Auth::guard('partner')->login($account);
        $request->session()->regenerate();

        return redirect()->route('agent.dashboard');
    }

    public function login(PartnerAccountAuthRequest $request): RedirectResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);
        if (! PartnerAccount::where('email', $credentials['email'])->exists()) {
            $legacy = Partner::where('type', Partner::TYPE_TRAVEL)->where('email', $credentials['email'])->first();
            if ($legacy?->password && Hash::check($credentials['password'], $legacy->password)) {
                $this->linkLegacyAccount($credentials['email']);
            }
        }
        if (! Auth::guard('partner')->attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }
        $request->session()->regenerate();

        return redirect()->route('agent.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('partner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('agent.login');
    }

    public function sendResetLink(PartnerAccountAuthRequest $request): RedirectResponse
    {
        $email = $request->validated('email');
        $this->linkLegacyAccount($email);
        try {
            Password::broker('partner_accounts')->sendResetLink(['email' => $email]);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['email' => 'Tautan pemulihan belum dapat dikirim. Silakan coba lagi nanti.']);
        }

        return back()->with('status', 'Jika email terdaftar, tautan pemulihan kata sandi akan dikirim.');
    }

    public function resetPassword(PartnerAccountAuthRequest $request): RedirectResponse
    {
        $status = Password::broker('partner_accounts')->reset(
            $request->safe()->only(['email', 'password', 'password_confirmation', 'token']),
            function (PartnerAccount $account, string $password): void {
                $account->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($account));
            },
        );
        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => 'Tautan pemulihan tidak valid atau sudah kedaluwarsa.']);
        }

        return redirect()->route('agent.login')->with('status', 'Kata sandi diperbarui. Silakan masuk.');
    }

    private function linkLegacyAccount(string $email): ?PartnerAccount
    {
        return DB::transaction(function () use ($email): ?PartnerAccount {
            $legacy = Partner::where('type', Partner::TYPE_TRAVEL)->where('email', $email)->whereNull('partner_account_id')->lockForUpdate()->first();
            if (! $legacy || ! $legacy->password) {
                return null;
            }
            $account = PartnerAccount::firstOrCreate(['email' => $email], ['name' => $legacy->contact_name ?: $legacy->name, 'password' => $legacy->password]);
            if ($account->application()->exists()) {
                return null;
            }
            $legacy->update(['partner_account_id' => $account->id]);

            return $account;
        }, 3);
    }
}
