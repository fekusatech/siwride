<?php

use App\Models\Customer;
use App\Models\Partner;
use App\Models\PartnerAccount;
use App\Models\User;
use App\Notifications\PartnerAccountPasswordReset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

beforeEach(function () {
    $this->credentials = ['name' => 'Pemilik Travel', 'email' => 'owner@example.com', 'password' => 'TravelSecret2026!', 'password_confirmation' => 'TravelSecret2026!'];
});

it('creates a separate owner account without an agency application', function () {
    $this->post('/agent/register', [...$this->credentials, 'role' => 'admin', 'status' => 'active', 'partner_account_id' => 123])
        ->assertSessionHasNoErrors()->assertRedirect('/agent');
    $account = PartnerAccount::sole();
    expect(Hash::check($this->credentials['password'], $account->password))->toBeTrue()
        ->and(Partner::count())->toBe(0)->and($account->toArray())->not->toHaveKey('password');
    $this->assertAuthenticatedAs($account, 'partner');
    $this->assertGuest('web');
    $this->get('/agent')->assertInertia(fn ($page) => $page->component('Public/PartnerPortal')->where('application', null)->where('canUseFeatures', false));
});

it('requires an owner account for the application and portal', function () {
    foreach (['/agent', '/agent/application', '/become-partner/register', '/agent/features/orders'] as $url) {
        $this->get($url)->assertRedirect('/agent/login');
    }
    $this->post('/become-partner', [])->assertRedirect('/agent/login');
    $this->postJson('/become-partner', [])->assertUnauthorized();
});

it('does not accept other authentication guards as agency owners', function (string $kind) {
    $model = $kind === 'customer' ? Customer::factory()->create() : User::factory()->create(['role' => $kind]);
    $this->actingAs($model, $kind === 'customer' ? 'customer' : 'web');
    $this->get('/agent')->assertRedirect('/agent/login');
    $this->post('/become-partner', [])->assertRedirect('/agent/login');
})->with(['customer', 'driver', 'admin']);

it('authenticates owners and invalidates their session on logout', function () {
    $account = PartnerAccount::factory()->create(['email' => 'owner@example.com']);
    $this->post('/agent/login', ['email' => ' OWNER@EXAMPLE.COM ', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->assertGuest('partner');
    $this->post('/agent/login', $this->credentials)->assertSessionHasNoErrors()->assertRedirect('/agent');
    $this->assertAuthenticatedAs($account, 'partner');
    $this->post('/agent/logout')->assertRedirect('/agent/login');
    $this->assertGuest('partner');
    $this->get('/agent')->assertRedirect('/agent/login');
});

it('shows only the authenticated owners application and current review status', function (string $status) {
    $account = PartnerAccount::factory()->create();
    Partner::factory()->travel()->create(['name' => 'Other private agency', 'rejection_reason' => 'Other secret reason']);
    $application = Partner::factory()->travel()->create(['partner_account_id' => $account->id, 'status' => $status, 'rejection_reason' => $status === 'rejected' ? 'NIB tidak sesuai' : null]);
    $this->actingAs($account, 'partner')->get('/agent?partner_id=999')
        ->assertInertia(fn ($page) => $page->component('Public/PartnerPortal')->where('application.id', $application->id)->where('application.status', $status)
            ->where('canUseFeatures', $status === 'active')->where('application.rejection_reason', $status === 'rejected' ? 'NIB tidak sesuai' : null)
            ->missing('application.nik')->missing('application.nib_document')->missing('account.password'));
})->with(['pending', 'active', 'rejected']);

it('locks feature endpoints on the server until approval', function (?string $status) {
    $account = PartnerAccount::factory()->create();
    if ($status) {
        Partner::factory()->travel()->create(['partner_account_id' => $account->id, 'status' => $status]);
    }
    $this->actingAs($account, 'partner');
    foreach (['orders', 'services', 'team', 'reports'] as $feature) {
        $this->get('/agent/features/'.$feature)->assertForbidden();
    }
})->with([null, 'pending', 'rejected']);

it('unlocks coming soon pages after admin approval and locks them again after rejection', function () {
    Http::fake();
    $account = PartnerAccount::factory()->create();
    $application = Partner::factory()->travel()->create(['partner_account_id' => $account->id]);
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin, 'web')->patch('/admin/partners/'.$application->id.'/approve')->assertSessionHasNoErrors();
    $this->actingAs($account, 'partner')->get('/agent/features/orders')->assertInertia(fn ($page) => $page->where('feature', 'orders')->where('canUseFeatures', true));
    $this->get('/agent/features/unknown')->assertNotFound();
    $this->actingAs($admin, 'web')->patch('/admin/partners/'.$application->id.'/reject', ['rejection_reason' => 'Dokumen perlu diperiksa ulang'])->assertSessionHasNoErrors();
    $this->actingAs($account, 'partner')->get('/agent/features/orders')->assertForbidden();
    $this->get('/agent')->assertInertia(fn ($page) => $page->where('application.status', 'rejected')->where('application.rejection_reason', 'Dokumen perlu diperiksa ulang'));
    Http::assertSentCount(2);
});

it('blocks repeat applications and redirects owners to their existing status', function (string $status) {
    Storage::fake('local');
    $account = PartnerAccount::factory()->create();
    Partner::factory()->travel()->create(['partner_account_id' => $account->id, 'status' => $status]);
    $this->actingAs($account, 'partner')->get('/become-partner/register')->assertRedirect('/agent');
    $this->post('/become-partner', ['name' => 'Duplicate'])->assertForbidden();
    expect(Partner::count())->toBe(1)->and(Storage::disk('local')->allFiles())->toBeEmpty();
})->with(['pending', 'active', 'rejected']);

it('enforces a unique owner relationship in the database', function () {
    $account = PartnerAccount::factory()->create();
    Partner::factory()->travel()->create(['partner_account_id' => $account->id]);
    expect(fn () => Partner::factory()->travel()->create(['partner_account_id' => $account->id]))->toThrow(UniqueConstraintViolationException::class);
});

it('links a legacy travel application only after valid credentials and preserves its identity', function () {
    $legacy = Partner::factory()->travel()->create(['email' => 'owner@example.com', 'password' => Hash::make('TravelSecret2026!')]);
    $this->post('/agent/login', ['email' => $legacy->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    expect(PartnerAccount::count())->toBe(0)->and($legacy->fresh()->partner_account_id)->toBeNull();
    $this->post('/agent/login', $this->credentials)->assertSessionHasNoErrors()->assertRedirect('/agent');
    expect(PartnerAccount::count())->toBe(1)->and(Partner::count())->toBe(1)->and($legacy->fresh()->partner_account_id)->toBe(PartnerAccount::sole()->id);
    $this->get('/agent')->assertInertia(fn ($page) => $page->where('application.id', $legacy->id));
});

it('does not provision a legacy guide as a travel account', function () {
    Partner::factory()->guide()->create(['email' => 'owner@example.com', 'password' => Hash::make('TravelSecret2026!')]);
    $this->post('/agent/login', $this->credentials)->assertSessionHasErrors('email');
    expect(PartnerAccount::count())->toBe(0);
});

it('normalizes account emails and rejects existing and legacy duplicates', function (bool $legacy) {
    if ($legacy) {
        Partner::factory()->travel()->create(['email' => 'owner@example.com']);
    } else {
        PartnerAccount::factory()->create(['email' => 'owner@example.com']);
    }
    $this->post('/agent/register', [...$this->credentials, 'email' => ' OWNER@EXAMPLE.COM '])->assertSessionHasErrors('email');
})->with([false, true]);

it('requires every owner registration field', function (string $field) {
    unset($this->credentials[$field]);
    $this->post('/agent/register', $this->credentials)->assertSessionHasErrors($field);
    expect(PartnerAccount::count())->toBe(0)->and(Partner::count())->toBe(0);
})->with(['name', 'email', 'password', 'password_confirmation']);

it('rejects malformed owner registration input', function (string $field, mixed $value) {
    $this->credentials[$field] = $value;
    if ($field === 'password' && is_string($value)) {
        $this->credentials['password_confirmation'] = $value;
    }
    $this->post('/agent/register', $this->credentials)->assertSessionHasErrors($field);
    expect(PartnerAccount::count())->toBe(0)->and(Partner::count())->toBe(0);
})->with([
    'blank name' => ['name', '   '], 'long name' => ['name', str_repeat('a', 256)], 'name array' => ['name', ['Owner']],
    'invalid email' => ['email', 'invalid-email'], 'long email' => ['email', str_repeat('a', 245).'@example.com'], 'email array' => ['email', ['test@example.com']],
    'short password' => ['password', 'short'], 'blank password' => ['password', str_repeat(' ', 8)], 'password array' => ['password', ['secret-pass']],
    'password null byte' => ['password', "secret\0pass"], 'password exceeds bcrypt bytes' => ['password', str_repeat('a', 73)], 'password unicode exceeds bcrypt bytes' => ['password', str_repeat('é', 37)],
    'confirmation array' => ['password_confirmation', ['secret-pass']],
]);

it('rejects mismatching passwords when creating the owner account', function () {
    $this->post('/agent/register', [...$this->credentials, 'password_confirmation' => 'different'])->assertSessionHasErrors('password');
});

it('exposes and enforces configured password requirements for accounts', function () {
    $default = Password::$defaultCallback;
    Password::defaults(fn () => Password::min(12)->mixedCase()->letters()->numbers()->symbols());
    try {
        $this->get('/agent/register')->assertInertia(fn ($page) => $page->where('passwordRequirements.min', 12)->where('passwordRequirements.mixedCase', true)->where('passwordRequirements.numbers', true)->where('passwordRequirements.symbols', true));
        $this->post('/agent/register', [...$this->credentials, 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])->assertSessionHasErrors('password');
        $this->post('/agent/register', $this->credentials)->assertSessionHasNoErrors();
    } finally {
        Password::$defaultCallback = $default;
    }
});

it('accepts account passwords exactly at the bcrypt byte limit', function () {
    $this->post('/agent/register', [...$this->credentials, 'password' => str_repeat('a', 72), 'password_confirmation' => str_repeat('a', 72)])->assertSessionHasNoErrors();
    expect(Hash::check(str_repeat('a', 72), PartnerAccount::sole()->password))->toBeTrue();
});

it('resets owner passwords using a separate broker and single-use token', function () {
    Notification::fake();
    $account = PartnerAccount::factory()->create(['email' => 'owner@example.com']);
    $this->post('/agent/forgot-password', ['email' => $account->email])->assertSessionHasNoErrors()->assertSessionHas('status');
    $token = null;
    Notification::assertSentTo($account, PartnerAccountPasswordReset::class, function ($notification) use ($account, &$token) {
        $token = $notification->token;
        expect($notification->toMail($account)->actionUrl)->toContain('/agent/reset-password');

        return true;
    });
    $this->assertDatabaseHas('partner_password_reset_tokens', ['email' => $account->email]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $account->email]);
    $data = ['email' => $account->email, 'token' => $token, 'password' => 'New-Travel2026!', 'password_confirmation' => 'New-Travel2026!'];
    $this->post('/agent/reset-password', [...$data, 'token' => 'wrong'])->assertSessionHasErrors('email');
    $this->post('/agent/reset-password', $data)->assertSessionHasNoErrors()->assertRedirect('/agent/login');
    expect(Hash::check($data['password'], $account->fresh()->password))->toBeTrue();
    $this->post('/agent/reset-password', $data)->assertSessionHasErrors('email');
});

it('supports legacy password recovery without creating a duplicate application', function () {
    Notification::fake();
    $legacy = Partner::factory()->travel()->create(['email' => 'owner@example.com']);
    $this->post('/agent/forgot-password', ['email' => $legacy->email])->assertSessionHas('status');
    expect(Partner::count())->toBe(1)->and($legacy->fresh()->partner_account_id)->not->toBeNull();
    Notification::assertSentTo(PartnerAccount::sole(), PartnerAccountPasswordReset::class);
});

it('reports a reset email delivery failure without changing credentials', function () {
    $account = PartnerAccount::factory()->create(['email' => 'owner@example.com']);
    Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP unavailable'));
    $this->post('/agent/forgot-password', ['email' => $account->email])
        ->assertSessionHasErrors('email')->assertSessionMissing('status');
    expect($account->fresh()->password)->toBe($account->password);
    $this->assertGuest('partner');
});

it('does not disclose whether a reset email exists', function () {
    Notification::fake();
    $this->post('/agent/forgot-password', ['email' => 'unknown@example.com'])->assertSessionHas('status', 'Jika email terdaftar, tautan pemulihan kata sandi akan dikirim.');
    Notification::assertNothingSent();
});

it('rate limits account authentication', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post('/agent/login', ['email' => 'unknown@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
    }
    $this->post('/agent/login', ['email' => 'unknown@example.com', 'password' => 'wrong'])->assertTooManyRequests();
});

it('opens the application page before submitting and shows its progress afterwards', function (?string $status) {
    $account = PartnerAccount::factory()->create();
    $application = $status ? Partner::factory()->travel()->create(['partner_account_id' => $account->id, 'status' => $status, 'rejection_reason' => $status === 'rejected' ? 'NIB tidak sesuai' : null]) : null;
    $this->actingAs($account, 'partner')->get('/agent/application')
        ->assertSuccessful()->assertInertia(fn ($page) => $page->component('Public/PartnerPortal')
        ->where('section', 'application')->where('account.id', $account->id)
        ->where('application', fn ($value) => $application ? $value['id'] === $application->id && $value['status'] === $status : $value === null)
        ->where('canUseFeatures', $status === 'active')->missing('account.password'));
})->with([null, 'pending', 'active', 'rejected']);
