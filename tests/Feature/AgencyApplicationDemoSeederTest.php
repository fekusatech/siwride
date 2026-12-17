<?php

use App\Models\Partner;
use App\Models\PartnerAccount;
use App\Models\PartnerApplicationReview;
use App\Models\User;
use Database\Seeders\AgencyApplicationDemoSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

it('seeds private demo applications once without resetting manual testing or sending notifications', function () {
    Storage::fake('local');
    Queue::fake();
    $this->seed(AgencyApplicationDemoSeeder::class);
    expect(Partner::count())->toBe(4)
        ->and(PartnerAccount::count())->toBe(4)
        ->and(PartnerApplicationReview::count())->toBe(7)
        ->and(Partner::pluck('status')->sort()->values()->all())->toBe(['active', 'changes_requested', 'pending', 'rejected']);
    $admin = User::where('email', 'agency.admin@example.com')->sole();
    expect($admin->isAdmin())->toBeTrue()
        ->and(Hash::check('TravelDemo2026!', $admin->password))->toBeTrue();
    $admin->update(['lastname' => 'Changed during manual testing']);
    foreach (Partner::all() as $partner) {
        expect($partner->isAgencyApplication())->toBeTrue()
            ->and(Hash::check('TravelDemo2026!', $partner->account->password))->toBeTrue();
        foreach (['nik_image', 'nib_document', 'npwp_document'] as $field) {
            Storage::disk('local')->assertExists($partner->{$field});
        }
    }
    $pending = Partner::where('status', 'pending')->firstOrFail();
    $pending->update(['name' => 'Changed during manual testing']);
    $this->seed(AgencyApplicationDemoSeeder::class);
    expect(Partner::count())->toBe(4)
        ->and($pending->fresh()->name)->toBe('Changed during manual testing')
        ->and(Storage::disk('local')->allFiles())->toHaveCount(12);
    expect($admin->fresh()->lastname)->toBe('Changed during manual testing')
        ->and(User::where('email', 'agency.admin@example.com')->count())->toBe(1);
    Queue::assertNothingPushed();
});
