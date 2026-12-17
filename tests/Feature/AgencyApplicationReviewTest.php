<?php

use App\Jobs\SendPartnerReviewNotification;
use App\Models\Partner;
use App\Models\PartnerAccount;
use App\Models\PartnerApplicationReview;
use App\Models\User;
use App\Services\PartnerApplicationWorkflow;
use App\Services\WhatsAppService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->account = PartnerAccount::factory()->create();
    $this->partner = Partner::factory()->create([
        'type' => 'travel', 'partner_account_id' => $this->account->id,
        'status' => 'pending', 'application_version' => 1, 'submitted_at' => now(),
        'contact_name' => 'Owner Travel', 'business_address' => 'Office 1', 'operating_city' => 'Denpasar',
        'nib' => '1234567890123', 'nik' => '1234567890123456', 'npwp' => '1234567890123456',
        'nik_image' => UploadedFile::fake()->image('id.jpg')->store('partners/documents', 'local'),
        'nib_document' => UploadedFile::fake()->image('nib.png')->store('partners/documents', 'local'),
        'npwp_document' => UploadedFile::fake()->image('tax.jpg')->store('partners/documents', 'local'),
    ]);
    $this->actingAs($this->admin);
});

function agencyChanges(): array
{
    return ['application_version' => 1, 'requested_changes' => [
        ['field' => 'phone', 'message' => 'Please use a reachable WhatsApp number.'],
        ['field' => 'nib_document', 'message' => 'Please upload a clear NIB document.'],
    ]];
}

it('lists only account-linked travel applications and filters them without exposing identity data', function () {
    Partner::factory()->create(['type' => 'guide']);
    Partner::factory()->create(['type' => 'travel', 'status' => 'pending']);
    $this->get(route('admin.agency-applications.index', ['search' => $this->partner->name, 'status' => 'pending']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/AgencyApplications/Index')
        ->has('applications.data', 1)->where('counts.pending', 1)
        ->missing('applications.data.0.nik')->missing('applications.data.0.password'));
});

it('shows legal data and previews documents only to admins', function () {
    $this->get(route('admin.agency-applications.show', $this->partner))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('application.nik', '1234567890123456')->has('documents', 3));
    $this->get(route('admin.partners.document', [$this->partner, 'nik_image', 'preview' => 1]))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Disposition', 'inline; filename=nik_image.jpg');
    $this->actingAs(User::factory()->create(['role' => 'customer']))
        ->get(route('admin.agency-applications.show', $this->partner))->assertForbidden();
    $this->get(route('admin.partners.document', [$this->partner, 'nik_image']))->assertForbidden();
});

it('approves without a checklist and records one decision and one notification', function () {
    $url = route('admin.partners.approve', $this->partner);
    $this->patch($url, ['application_version' => 1])->assertSessionHasNoErrors();
    expect($this->partner->fresh()->status)->toBe('active')
        ->and($this->partner->fresh()->approved_at)->not->toBeNull()
        ->and($this->partner->reviews()->count())->toBe(1);
    Queue::assertPushed(SendPartnerReviewNotification::class, 1);
    $this->get(route('admin.agency-applications.show', $this->partner))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('reviews.0.actor', $this->admin->name)->where('reviews.0.action', 'approve'));
    $this->patch($url, ['application_version' => 1])->assertSessionHasErrors('review');
    expect($this->partner->reviews()->count())->toBe(1);
});

it('requires reasons for rejection and per-field correction instructions', function () {
    $this->patch(route('admin.partners.reject', $this->partner), ['application_version' => 1])->assertSessionHasErrors('rejection_reason');
    $url = route('admin.agency-applications.request-changes', $this->partner);
    $this->patch($url, ['application_version' => 1, 'requested_changes' => []])->assertSessionHasErrors('requested_changes');
    $this->patch($url, ['application_version' => 1, 'requested_changes' => [['field' => 'email', 'message' => 'Change it']]])->assertSessionHasErrors('requested_changes.0.field');
    $this->patch($url, ['application_version' => 1, 'requested_changes' => [['field' => 'phone', 'message' => '']]])->assertSessionHasErrors('requested_changes.0.message');
    $this->patch($url, ['application_version' => 1, 'requested_changes' => [['field' => 'phone', 'message' => str_repeat('a', 2001)]]])->assertSessionHasErrors('requested_changes.0.message');
});

it('reopens a rejection and resubmits corrections on the same application', function () {
    $this->patch(route('admin.partners.reject', $this->partner), ['application_version' => 1, 'rejection_reason' => 'Registration details do not match.'])->assertSessionHasNoErrors();
    $this->patch(route('admin.agency-applications.request-changes', $this->partner), agencyChanges())->assertSessionHasNoErrors();
    $original = $this->partner->only(['id', 'slug', 'partner_account_id', 'nik_image', 'npwp_document']);
    $oldDocument = $this->partner->nib_document;
    $this->actingAs($this->account, 'partner');
    Auth::shouldUse('web');
    $this->get(route('agent.application.corrections'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('section', 'corrections')->where('application.status', 'changes_requested')->missing('application.values.nik'));
    $this->post(route('agent.application.resubmit'), ['application_version' => 1, 'phone' => '081234567890', 'nib_document' => UploadedFile::fake()->image('new.png')])->assertSessionHasNoErrors()->assertRedirect(route('agent.application'));
    $partner = $this->partner->fresh();
    expect($partner->only(array_keys($original)))->toBe($original)
        ->and($partner->status)->toBe('pending')->and($partner->application_version)->toBe(2)
        ->and($partner->rejection_reason)->toBeNull()->and($partner->requested_changes)->toBeNull()
        ->and($partner->reviews()->pluck('action')->all())->toBe(['reject', 'reopened', 'resubmitted']);
    Storage::disk('local')->assertMissing($oldDocument);
    Storage::disk('local')->assertExists($partner->nib_document);
    Storage::disk('local')->assertExists($partner->nik_image);
    expect($partner->reviews()->latest('id')->first()->changed_fields)->toBe(['phone', 'nib_document']);
    $this->actingAs($this->admin);
    $this->patch(route('admin.partners.approve', $partner), ['application_version' => 1])->assertSessionHasErrors('application_version');
    $this->patch(route('admin.partners.approve', $partner), ['application_version' => 2])->assertSessionHasNoErrors();
});

it('rejects extra fields and invalid replacement files before storing anything', function () {
    $this->patch(route('admin.agency-applications.request-changes', $this->partner), agencyChanges());
    $files = Storage::disk('local')->allFiles();
    $this->actingAs($this->account, 'partner');
    Auth::shouldUse('web');
    $url = route('agent.application.resubmit');
    $this->post($url, ['application_version' => 1, 'phone' => 'letters', 'name' => 'Unauthorized', 'status' => 'active', 'nib_document' => UploadedFile::fake()->create('bad.txt', 1, 'text/plain')])
        ->assertSessionHasErrors(['phone', 'name', 'status', 'nib_document']);
    $this->post($url, ['application_version' => 1, 'phone' => '081234567890', 'nib_document' => UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf')])->assertSessionHasErrors('nib_document');
    expect(Storage::disk('local')->allFiles())->toBe($files)->and($this->partner->fresh()->status)->toBe('changes_requested');
});

it('keeps existing documents and rolls back new files when resubmission fails', function () {
    $this->patch(route('admin.agency-applications.request-changes', $this->partner), agencyChanges());
    $files = Storage::disk('local')->allFiles();
    PartnerApplicationReview::creating(function (PartnerApplicationReview $review): void {
        if ($review->action === 'resubmitted') {
            throw new RuntimeException('Simulated database failure');
        }
    });
    try {
        $this->actingAs($this->account, 'partner');
        Auth::shouldUse('web');
        $this->withoutExceptionHandling()->post(route('agent.application.resubmit'), ['application_version' => 1, 'phone' => '081234567890', 'nib_document' => UploadedFile::fake()->image('new.png')]);
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Simulated database failure');
    } finally {
        PartnerApplicationReview::flushEventListeners();
    }
    expect(Storage::disk('local')->allFiles())->toBe($files)->and($this->partner->fresh()->status)->toBe('changes_requested')->and($this->partner->fresh()->application_version)->toBe(1);
});

it('isolates accounts and keeps pending rejected and approved applications locked', function () {
    $this->actingAs(PartnerAccount::factory()->create(), 'partner');
    Auth::shouldUse('web');
    $this->post(route('agent.application.resubmit'), ['application_version' => 1])->assertForbidden();
    $this->actingAs($this->account, 'partner');
    Auth::shouldUse('web');
    foreach (['pending', 'rejected', 'active'] as $status) {
        $this->partner->update(['status' => $status]);
        $this->post(route('agent.application.resubmit'), ['application_version' => 1])->assertForbidden();
    }
});

it('hides internal notes and identity from public responses', function () {
    $this->post(route('admin.agency-applications.notes', $this->partner), ['application_version' => 1, 'note' => 'Private admin discussion'])->assertSessionHasNoErrors();
    $this->get(route('admin.agency-applications.show', $this->partner))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('reviews.0.actor', $this->admin->name)->where('reviews.0.reason', 'Private admin discussion'));
    $this->actingAs($this->account, 'partner');
    Auth::shouldUse('web');
    $this->get(route('agent.application'))->assertInertia(fn (Assert $page) => $page->has('reviewHistory', 0)->missing('application.nik')->missing('application.nib_document'));
    $this->partner->update(['status' => 'active']);
    $this->get(route('partners.show', $this->partner->slug))->assertDontSee('Private admin discussion')->assertDontSee('1234567890123456');
});

it('blocks legacy edit and delete bypasses for agency applications', function () {
    $this->get(route('admin.partners.edit', $this->partner))->assertRedirect(route('admin.agency-applications.show', $this->partner));
    $this->put(route('admin.partners.update', $this->partner), ['status' => 'active'])->assertForbidden();
    $this->delete(route('admin.partners.destroy', $this->partner))->assertForbidden();
    expect($this->partner->fresh()->status)->toBe('pending');
});

it('tracks failed delivery without reversing the decision and resends only once', function () {
    config(['services.whatsapp.agency_review_mode' => 'live', 'services.whatsapp.agency_review_test_recipient' => $this->partner->phone]);
    Http::fake(['*' => Http::sequence()->push([], 503)->push([], 200)]);
    $this->patch(route('admin.partners.approve', $this->partner), ['application_version' => 1]);
    $review = $this->partner->reviews()->sole();
    $job = new SendPartnerReviewNotification($review->id);
    $job->handle(app(WhatsAppService::class), app(PartnerApplicationWorkflow::class));
    expect($review->fresh()->notification_status)->toBe('failed')->and($this->partner->fresh()->status)->toBe('active');
    $this->post(route('admin.agency-applications.retry', [$this->partner, $review]))->assertSessionHasNoErrors();
    $job->handle(app(WhatsAppService::class), app(PartnerApplicationWorkflow::class));
    $job->handle(app(WhatsAppService::class), app(PartnerApplicationWorkflow::class));
    expect($review->fresh()->notification_status)->toBe('sent')->and($review->fresh()->notification_attempts)->toBe(2);
    Http::assertSentCount(2);
});

it('skips a rejection notification after the admin reopens the application', function () {
    config(['services.whatsapp.agency_review_mode' => 'live', 'services.whatsapp.agency_review_test_recipient' => $this->partner->phone]);
    $this->patch(route('admin.partners.reject', $this->partner), ['application_version' => 1, 'rejection_reason' => 'Incorrect document']);
    $rejection = $this->partner->reviews()->sole();
    $this->patch(route('admin.agency-applications.request-changes', $this->partner), agencyChanges());
    (new SendPartnerReviewNotification($rejection->id))->handle(app(WhatsAppService::class), app(PartnerApplicationWorkflow::class));
    expect($rejection->fresh()->notification_status)->toBe('skipped');
    Http::assertNothingSent();
    $this->post(route('admin.agency-applications.retry', [$this->partner, $rejection]))->assertSessionHasErrors('review');
});

it('does not contact WhatsApp in log mode or for a local recipient outside the allowlist', function (string $mode, ?string $allowed) {
    config(['services.whatsapp.agency_review_mode' => $mode, 'services.whatsapp.agency_review_test_recipient' => $allowed]);
    $this->patch(route('admin.partners.approve', $this->partner), ['application_version' => 1])->assertSessionHasNoErrors();
    $review = $this->partner->reviews()->sole();
    (new SendPartnerReviewNotification($review->id))->handle(app(WhatsAppService::class), app(PartnerApplicationWorkflow::class));
    expect($review->fresh()->notification_status)->toBe('skipped')
        ->and($review->fresh()->notification_attempts)->toBe(0)
        ->and($this->partner->fresh()->status)->toBe('active');
    Http::assertNothingSent();
})->with([['log', null], ['live', null], ['live', '6200000000000'], ['invalid', null]]);

it('keeps decisions committed when queue dispatch fails and permits a later retry', function () {
    $dispatcher = Bus::getFacadeRoot();
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));
    $this->patch(route('admin.partners.approve', $this->partner), ['application_version' => 1])->assertSessionHasNoErrors();
    $review = $this->partner->reviews()->sole();
    expect($this->partner->fresh()->status)->toBe('active')
        ->and($review->notification_status)->toBe('failed');
    Bus::swap($dispatcher);
    $this->post(route('admin.agency-applications.retry', [$this->partner, $review]))->assertSessionHasNoErrors();
    $this->post(route('admin.agency-applications.retry', [$this->partner, $review]))->assertSessionHasErrors('review');
    Queue::assertPushed(SendPartnerReviewNotification::class, 1);
});

it('marks timed out notifications failed and does not reverse the decision', function () {
    $this->patch(route('admin.partners.approve', $this->partner), ['application_version' => 1]);
    $review = $this->partner->reviews()->sole();
    $job = new SendPartnerReviewNotification($review->id);
    $job->failed(new RuntimeException('Timeout'));
    expect($job->failOnTimeout)->toBeTrue()
        ->and($review->fresh()->notification_status)->toBe('failed')
        ->and($this->partner->fresh()->status)->toBe('active');
    Http::assertNothingSent();
});

it('records a transport exception as failed with one attempt', function () {
    config(['services.whatsapp.agency_review_mode' => 'live', 'services.whatsapp.agency_review_test_recipient' => $this->partner->phone]);
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));
    $this->patch(route('admin.partners.reject', $this->partner), ['application_version' => 1, 'rejection_reason' => 'Demo rejection']);
    $review = $this->partner->reviews()->sole();
    (new SendPartnerReviewNotification($review->id))->handle(app(WhatsAppService::class), app(PartnerApplicationWorkflow::class));
    expect($review->fresh()->notification_status)->toBe('failed')
        ->and($review->fresh()->notification_attempts)->toBe(1)
        ->and($this->partner->fresh()->status)->toBe('rejected');
});

it('allows admin approval when a required document is missing', function () {
    Storage::disk('local')->delete($this->partner->nib_document);
    $this->get(route('admin.agency-applications.show', $this->partner))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('documents.1.exists', false));
    $this->patch(route('admin.partners.approve', $this->partner), ['application_version' => 1])->assertSessionHasNoErrors();
    expect($this->partner->fresh()->status)->toBe('active');
});

it('rejects a second admin decision without another review or notification', function () {
    $this->patch(route('admin.agency-applications.request-changes', $this->partner), agencyChanges())->assertSessionHasNoErrors();
    $this->actingAs(User::factory()->create(['role' => 'admin']));
    $this->patch(route('admin.partners.approve', $this->partner), ['application_version' => 1])->assertSessionHasErrors('review');
    expect($this->partner->reviews()->count())->toBe(1)->and($this->partner->fresh()->status)->toBe('changes_requested');
    Queue::assertPushed(SendPartnerReviewNotification::class, 1);
});

it('does not duplicate a resubmission or send notifications for corrections and notes', function () {
    $this->patch(route('admin.agency-applications.request-changes', $this->partner), agencyChanges());
    Queue::fake();
    $this->post(route('admin.agency-applications.notes', $this->partner), ['application_version' => 1, 'note' => 'Reviewing corrections']);
    $this->actingAs($this->account, 'partner');
    Auth::shouldUse('web');
    $data = ['application_version' => 1, 'phone' => '081234567890', 'nib_document' => UploadedFile::fake()->image('replacement.png')];
    $this->post(route('agent.application.resubmit'), $data)->assertSessionHasNoErrors();
    $files = Storage::disk('local')->allFiles();
    $this->post(route('agent.application.resubmit'), $data)->assertForbidden();
    expect($this->partner->fresh()->application_version)->toBe(2)
        ->and($this->partner->reviews()->where('action', 'resubmitted')->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toBe($files);
    Queue::assertNothingPushed();
});

it('retains old documents when replacement storage fails', function (bool $throws) {
    $this->patch(route('admin.agency-applications.request-changes', $this->partner), agencyChanges());
    $disk = Storage::disk('local');
    $files = $disk->allFiles();
    $replacement = Mockery::mock(UploadedFile::fake()->image('replacement.png'))->makePartial();
    if ($throws) {
        $replacement->shouldReceive('store')->once()->andThrow(new RuntimeException('Disk unavailable'));
    } else {
        $replacement->shouldReceive('store')->once()->andReturn(false);
    }
    try {
        app(PartnerApplicationWorkflow::class)->correct($this->account, ['application_version' => 1, 'phone' => '6281234567890', 'nib_document' => $replacement]);
        test()->fail('Storage failure must be reported as a validation error.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('nib_document');
    }
    expect($disk->allFiles())->toBe($files)->and($this->partner->fresh()->status)->toBe('changes_requested');
})->with([true, false]);

it('keeps a successful correction when deleting the old document fails', function () {
    $this->patch(route('admin.agency-applications.request-changes', $this->partner), agencyChanges());
    $disk = Storage::disk('local');
    $replacement = Mockery::mock(UploadedFile::fake()->image('replacement.png'))->makePartial();
    $replacement->shouldReceive('store')->once()->andReturn('partners/documents/new.png');
    $disk->put('partners/documents/new.png', 'replacement');
    $mockDisk = Mockery::mock($disk)->makePartial();
    $mockDisk->shouldReceive('delete')->once()->andThrow(new RuntimeException('Cannot delete old file'));
    Storage::shouldReceive('disk')->with('local')->andReturn($mockDisk);
    app(PartnerApplicationWorkflow::class)->correct($this->account, ['application_version' => 1, 'phone' => '6281234567890', 'nib_document' => $replacement]);
    expect($this->partner->fresh()->status)->toBe('pending')->and($this->partner->fresh()->application_version)->toBe(2);
});

it('warns about unsupported document content without blocking the admin decision', function () {
    Storage::disk('local')->put($this->partner->nib_document, 'This is not an image or PDF.');
    $this->get(route('admin.agency-applications.show', $this->partner))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('documents.1.exists', false)->where('documents.1.mime', null));
    $this->patch(route('admin.partners.approve', $this->partner), ['application_version' => 1])->assertSessionHasNoErrors();
    expect($this->partner->fresh()->status)->toBe('active');
});
