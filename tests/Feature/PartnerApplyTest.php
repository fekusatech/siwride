<?php

use App\Models\Partner;
use App\Models\PartnerAccount;
use App\Services\PartnerApplicationWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

beforeEach(function () {
    Storage::fake('local');
    $this->account = PartnerAccount::factory()->create(['email' => 'apply@example.com']);
    $this->actingAs($this->account, 'partner');
    Auth::shouldUse('web');
    $this->application = [
        'type' => 'travel', 'name' => 'Bali Travel Co', 'contact_name' => 'Pemilik Travel',
        'business_address' => 'Jalan Bali 1', 'operating_city' => 'Denpasar',
        'email' => 'apply@example.com', 'phone' => '081234567890',
        'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        'nik' => '1234567890123456', 'nib' => '1234567890123', 'npwp' => '1234567890123456',
        'nik_image' => UploadedFile::fake()->image('ktp.jpg'),
        'nib_document' => UploadedFile::fake()->image('nib.png'),
        'npwp_document' => UploadedFile::fake()->image('npwp.png'),
    ];
});

it('renders the become-partner page', function () {
    $this->get('/become-partner')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Public/BecomePartner'));
});

it('creates a pending partner application', function () {
    $this->post('/become-partner', $this->application)->assertSessionHasNoErrors()->assertRedirect('/agent');

    $this->assertDatabaseHas('partners', [
        'email' => 'apply@example.com',
        'status' => Partner::STATUS_PENDING,
        'type' => Partner::TYPE_TRAVEL,
    ]);

    expect(Partner::first()->slug)->not->toBeEmpty();
});

it('rejects duplicate partner email', function () {
    Partner::factory()->create(['email' => 'apply@example.com']);

    $this->post('/become-partner', [
        'type' => 'guide',
        'name' => 'Another Guide',
        'email' => 'taken@example.com',
        'phone' => '089999999999',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertSessionHasErrors('email');

    expect(Partner::count())->toBe(1);
});

it('rejects invalid partner type', function () {
    $this->post('/become-partner', [
        'type' => 'chauffeur',
        'name' => 'Bad Type',
        'email' => 'badtype@example.com',
        'phone' => '088888888888',
        'password' => 'secret-pass',
        'password_confirmation' => 'secret-pass',
    ])->assertSessionHasErrors('type');
});

it('renders a separate registration page', function () {
    $this->get('/become-partner/register')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Public/PartnerRegister')->where('account.email', 'apply@example.com'));
});

it('shows application status in the portal after submission', function () {
    $this->followingRedirects()->post('/become-partner', $this->application)->assertInertia(fn ($page) => $page->component('Public/PartnerPortal')
        ->where('application.status', 'pending')->where('canUseFeatures', false));
});

it('rejects public guide registration even with complete documents', function () {
    $this->post('/become-partner', [...$this->application, 'type' => 'guide'])->assertSessionHasErrors('type');
    expect(Partner::count())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

it('removes newly uploaded documents when a later initial upload fails', function () {
    $this->partialMock(PartnerApplicationWorkflow::class, function (MockInterface $mock): void {
        $mock->shouldReceive('storeDocument')->with(Mockery::type(UploadedFile::class), 'nik_image')->once()->passthru();
        $mock->shouldReceive('storeDocument')->with(Mockery::type(UploadedFile::class), 'nib_document')->once()
            ->andThrow(ValidationException::withMessages(['nib_document' => 'Unable to save the document. Please try again.']));
    });
    $this->post('/become-partner', $this->application)->assertSessionHasErrors('nib_document');
    expect(Partner::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});
