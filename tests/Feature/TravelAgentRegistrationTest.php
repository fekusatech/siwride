<?php

use App\Models\Partner;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    Http::fake();
    $this->application = [
        'type' => 'travel', 'name' => 'Bali Travel', 'email' => 'travel@example.com',
        'phone' => '+62 812-3456-7890', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        'contact_name' => 'Pemilik Travel', 'business_address' => 'Jalan Bali 1', 'operating_city' => 'Denpasar',
        'nik' => '1234567890123456', 'nib' => '1234567890123', 'npwp' => '1234567890123456',
        'nik_image' => UploadedFile::fake()->image('ktp.jpg'),
        'nib_document' => UploadedFile::fake()->image('nib.png'),
        'npwp_document' => UploadedFile::fake()->image('npwp.jpg'),
    ];
});

it('stores a complete travel application privately without trusting approval fields', function () {
    $this->post('/become-partner', [...$this->application, 'status' => 'active', 'approved_at' => now(), 'rejection_reason' => 'injected'])
        ->assertSessionHasNoErrors()->assertRedirect('/become-partner/register')->assertSessionHas('status');
    $partner = Partner::sole();
    expect($partner->status)->toBe('pending')->and($partner->approved_at)->toBeNull()
        ->and($partner->rejection_reason)->toBeNull()->and($partner->phone)->toBe('6281234567890')
        ->and(Hash::check('secret-pass', $partner->password))->toBeTrue();
    foreach (['nik_image', 'nib_document', 'npwp_document'] as $field) {
        Storage::disk('local')->assertExists($partner->{$field});
        Storage::disk('public')->assertMissing($partner->{$field});
    }
    $this->assertGuest();
});

it('requires each travel business field and document', function (string $field) {
    unset($this->application[$field]);
    $this->post('/become-partner', $this->application)->assertSessionHasErrors($field);
    expect(Partner::count())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
})->with(['type', 'name', 'email', 'phone', 'password', 'password_confirmation', 'contact_name', 'business_address', 'operating_city', 'nik', 'nib', 'npwp', 'nik_image', 'nib_document', 'npwp_document']);

it('rejects duplicate whatsapp numbers in legacy formatting', function () {
    Partner::factory()->create(['phone' => '0812 3456 7890']);
    $this->post('/become-partner', $this->application)->assertSessionHasErrors('phone');
    expect(Partner::count())->toBe(1);
});

it('rejects invalid documents', function (string $kind) {
    $this->application['nib_document'] = match ($kind) {
        'size' => UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf'),
        'extension' => UploadedFile::fake()->image('document.gif'),
        'content' => UploadedFile::fake()->createWithContent('document.pdf', 'not a PDF')->mimeType('text/plain'),
    };
    $this->post('/become-partner', $this->application)->assertSessionHasErrors('nib_document');
    expect(Partner::count())->toBe(0);
})->with(['size', 'extension', 'content']);

it('rejects mismatching passwords', function () {
    $this->application['password_confirmation'] = 'different';
    $this->post('/become-partner', $this->application)->assertSessionHasErrors('password');
});

it('accepts PDF legal documents', function () {
    $this->application['nib_document'] = UploadedFile::fake()->createWithContent('nib.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
    $this->post('/become-partner', $this->application)->assertSessionHasNoErrors();
    expect(Partner::count())->toBe(1);
});

it('cleans uploaded documents if database creation fails', function () {
    $dispatcher = Partner::getEventDispatcher();
    Partner::creating(fn () => throw new RuntimeException('Database failure'));
    try {
        $this->withoutExceptionHandling();
        try {
            $this->post('/become-partner', $this->application);
            test()->fail('Expected database failure');
        } catch (RuntimeException $exception) {
            expect($exception->getMessage())->toBe('Database failure');
        }
        expect(Partner::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
    } finally {
        Partner::setEventDispatcher($dispatcher);
        Partner::flushEventListeners();
    }
});

it('only allows admins to download private documents', function () {
    $partner = Partner::factory()->create(['nik_image' => 'partners/documents/ktp.pdf']);
    Storage::disk('local')->put($partner->nik_image, '%PDF-private');
    $url = "/admin/partners/{$partner->id}/documents/nik_image";
    $this->get($url)->assertRedirect('/login-admin');
    $this->actingAs(User::factory()->create(['role' => 'driver']))->get($url)->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'admin']))->get($url)->assertDownload('nik_image.pdf');
    $this->get("/admin/partners/{$partner->id}/documents/password")->assertNotFound();
    $this->get("/admin/partners/{$partner->id}/documents/nib_document")->assertNotFound();
});

it('requires a reason when rejecting travel applications through either admin endpoint', function () {
    $partner = Partner::factory()->travel()->create();
    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->patch("/admin/partners/{$partner->id}/reject")->assertSessionHasErrors('rejection_reason');
    $this->put("/admin/partners/{$partner->id}", [...$partner->only(['type', 'name', 'email', 'phone']), 'status' => 'rejected'])
        ->assertSessionHasErrors('rejection_reason');
    expect($partner->fresh()->status)->toBe('pending');
    $this->patch("/admin/partners/{$partner->id}/reject", ['rejection_reason' => 'NIB tidak sesuai'])->assertSessionHasNoErrors();
    expect($partner->fresh()->rejection_reason)->toBe('NIB tidak sesuai');
    Http::assertSent(fn ($request) => str_contains($request['text'], 'NIB tidak sesuai'));
});

it('omits private data from public catalog and profile', function () {
    $partner = Partner::factory()->active()->create(['nik' => '1234567890123456', 'contact_name' => 'Private PIC']);
    foreach (['/partners', "/partners/{$partner->slug}"] as $url) {
        $this->get($url)->assertInertia(fn ($page) => $page
            ->missing($url === '/partners' ? 'partners.0.nik' : 'partner.nik')
            ->missing($url === '/partners' ? 'partners.0.contact_name' : 'partner.contact_name')
            ->missing($url === '/partners' ? 'partners.0.nik_image' : 'partner.nik_image'));
    }
});

it('moves legacy documents safely and can run twice', function () {
    $partner = Partner::factory()->create(['nik_image' => 'partners/nik/old.jpg']);
    $other = Partner::factory()->create(['nik_image' => $partner->nik_image]);
    Storage::disk('public')->put($partner->nik_image, 'legacy identity');
    $this->artisan('partners:privatize-documents')->assertSuccessful();
    Storage::disk('public')->assertMissing('partners/nik/old.jpg');
    expect(Storage::disk('local')->get($partner->fresh()->nik_image))->toBe('legacy identity')
        ->and($other->fresh()->nik_image)->toBe($partner->fresh()->nik_image);
    $this->artisan('partners:privatize-documents')->assertSuccessful();
});

it('cleans earlier documents when a later upload fails', function () {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('putFileAs')->twice()->andReturn('partners/documents/first.jpg', false);
    $disk->shouldReceive('delete')->once()->with(['partners/documents/first.jpg'])->andReturn(true);
    Storage::shouldReceive('disk')->with('local')->andReturn($disk);
    $this->withoutExceptionHandling();
    try {
        $this->post('/become-partner', $this->application);
        test()->fail('Expected upload failure');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Gagal menyimpan dokumen pendaftaran.');
    }
    expect(Partner::count())->toBe(0);
});

it('limits public application submissions', function () {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post('/become-partner', [])->assertSessionHasErrors();
    }
    $this->post('/become-partner', [])->assertTooManyRequests();
});

it('notifies a status change through the admin edit form', function () {
    $partner = Partner::factory()->travel()->create();
    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->put("/admin/partners/{$partner->id}", [...$partner->only(['type', 'name', 'email', 'phone']), 'status' => 'rejected', 'rejection_reason' => 'Dokumen belum valid'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($partner->fresh()->rejection_reason)->toBe('Dokumen belum valid');
    Http::assertSent(fn ($request) => str_contains($request['text'], 'Dokumen belum valid'));
});

it('keeps legacy data intact when a document is missing', function () {
    $partner = Partner::factory()->create(['nik_image' => 'partners/nik/missing.jpg']);
    $this->artisan('partners:privatize-documents')->assertFailed();
    expect($partner->fresh()->nik_image)->toBe('partners/nik/missing.jpg');
});

it('accepts documents at the 5 MB limit', function () {
    $this->application['nib_document'] = UploadedFile::fake()->image('nib.png')->size(5120);
    $this->post('/become-partner', $this->application)->assertSessionHasNoErrors();
    expect(Partner::count())->toBe(1);
});

it('rejects malformed registration input', function (string $field, mixed $value) {
    $this->application[$field] = $value;
    if ($field === 'password' && is_string($value)) {
        $this->application['password_confirmation'] = $value;
    }
    $this->post('/become-partner', $this->application)->assertSessionHasErrors($field);
    expect(Partner::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
})->with([
    'blank name' => ['name', " \t\n"],
    'blank contact' => ['contact_name', '   '],
    'blank city' => ['operating_city', '   '],
    'blank address' => ['business_address', '   '],
    'long name' => ['name', str_repeat('a', 256)],
    'long contact' => ['contact_name', str_repeat('a', 256)],
    'long city' => ['operating_city', str_repeat('a', 256)],
    'long address' => ['business_address', str_repeat('a', 2001)],
    'long description' => ['description', str_repeat('a', 2001)],
    'invalid email' => ['email', 'invalid-email'],
    'long email' => ['email', str_repeat('a', 245).'@example.com'],
    'email array' => ['email', ['test@example.com']],
    'phone array' => ['phone', ['081234567890']],
    'phone letters' => ['phone', '0812abc567890'],
    'phone short' => ['phone', '123'],
    'phone long' => ['phone', '6281234567890123456'],
    'phone misplaced plus' => ['phone', '0812+34567890'],
    'phone excessive separators' => ['phone', '0812'.str_repeat(' ', 50).'34567890'],
    'short password' => ['password', 'short'],
    'blank password' => ['password', str_repeat(' ', 8)],
    'password array' => ['password', ['secret-pass']],
    'password null byte' => ['password', "secret\0pass"],
    'password exceeds bcrypt bytes' => ['password', str_repeat('a', 73)],
    'password unicode exceeds bcrypt bytes' => ['password', str_repeat('é', 37)],
    'confirmation array' => ['password_confirmation', ['secret-pass']],
    'NIK letters' => ['nik', '123456789012345a'],
    'NIK too short' => ['nik', '123456789012345'],
    'NIK numeric instead of text' => ['nik', 1234567890123456],
    'NIB too long' => ['nib', '12345678901234'],
    'NIB letters' => ['nib', '123456789012a'],
    'NPWP too short' => ['npwp', '12345678901234'],
    'NPWP too long' => ['npwp', '12345678901234567'],
    'NPWP letters' => ['npwp', '12345678901234a'],
    'type array' => ['type', ['travel']],
    'name array' => ['name', ['Travel']],
    'contact array' => ['contact_name', ['PIC']],
    'address array' => ['business_address', ['Bali']],
    'city array' => ['operating_city', ['Denpasar']],
    'description array' => ['description', ['Tour']],
    'NIK array' => ['nik', ['1234567890123456']],
    'NIB array' => ['nib', ['1234567890123']],
    'NPWP array' => ['npwp', ['1234567890123456']],
]);

it('checks each uploaded document extension content and size', function (string $field, string $kind) {
    $this->application[$field] = match ($kind) {
        'oversize' => UploadedFile::fake()->create('file.pdf', 5121, 'application/pdf'),
        'extension' => UploadedFile::fake()->create('file.txt', 10, 'application/pdf'),
        'mime' => UploadedFile::fake()->create('file.pdf', 10, 'text/plain'),
        'scalar' => 'not-a-file',
        'array' => ['not-a-file'],
    };
    $this->post('/become-partner', $this->application)->assertSessionHasErrors($field);
    expect(Partner::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
})->with(['nik_image', 'nib_document', 'npwp_document'])->with(['oversize', 'extension', 'mime', 'scalar', 'array']);

it('normalizes contacts and preserves leading zeroes in legal identifiers', function () {
    $this->application['email'] = ' TRAVEL@EXAMPLE.COM ';
    $this->application['phone'] = ' +62 (812) 3456-7890 ';
    $this->application['nik'] = '0123456789012345';
    $this->application['nib'] = '0123456789012';
    $this->application['npwp'] = '012345678901234';
    $this->post('/become-partner', $this->application)->assertSessionHasNoErrors();
    $partner = Partner::sole();
    expect($partner->email)->toBe('travel@example.com')->and($partner->phone)->toBe('6281234567890')
        ->and($partner->nik)->toBe('0123456789012345')->and($partner->nib)->toBe('0123456789012')->and($partner->npwp)->toBe('012345678901234');
});

it('accepts the text length boundaries and optional description', function (?string $description) {
    $this->application['name'] = str_repeat('a', 255);
    $this->application['contact_name'] = str_repeat('a', 255);
    $this->application['operating_city'] = str_repeat('a', 255);
    $this->application['business_address'] = str_repeat('a', 2000);
    $this->application['description'] = $description;
    $this->post('/become-partner', $this->application)->assertSessionHasNoErrors();
    expect(Partner::sole()->description)->toBe($description === '' ? null : $description);
})->with([null, '', str_repeat('a', 2000)]);

it('exposes and enforces the configured password requirements', function () {
    $default = Password::$defaultCallback;
    Password::defaults(fn () => Password::min(12)->mixedCase()->letters()->numbers()->symbols());
    try {
        $this->get('/become-partner/register')->assertInertia(fn ($page) => $page
            ->where('passwordRequirements.min', 12)->where('passwordRequirements.mixedCase', true)
            ->where('passwordRequirements.numbers', true)->where('passwordRequirements.symbols', true));
        $this->post('/become-partner', $this->application)->assertSessionHasErrors('password');
        $this->application['password'] = $this->application['password_confirmation'] = 'Strong-Travel123!';
        $this->post('/become-partner', $this->application)->assertSessionHasNoErrors();
        expect(Partner::count())->toBe(1);
    } finally {
        Password::$defaultCallback = $default;
    }
});

it('accepts passwords exactly at the bcrypt byte limit', function () {
    $this->application['password'] = $this->application['password_confirmation'] = str_repeat('a', 72);
    $this->post('/become-partner', $this->application)->assertSessionHasNoErrors();
    expect(Hash::check(str_repeat('a', 72), Partner::sole()->password))->toBeTrue();
});

it('rejects a duplicate email after normalization', function () {
    Partner::factory()->create(['email' => 'travel@example.com']);
    $this->application['email'] = ' TRAVEL@EXAMPLE.COM ';
    $this->post('/become-partner', $this->application)->assertSessionHasErrors('email');
    expect(Partner::count())->toBe(1);
});
