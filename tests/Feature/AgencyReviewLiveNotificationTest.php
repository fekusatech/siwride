<?php

use App\Jobs\SendPartnerReviewNotification;
use App\Models\Partner;
use App\Models\PartnerAccount;
use App\Models\User;
use App\Services\PartnerApplicationWorkflow;
use App\Services\WhatsAppService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('sends one real agency review test notification to the configured recipient', function (string $action) {
    if (getenv('PARTNER_REVIEW_LIVE_TEST') !== '1') {
        $this->markTestSkipped('Opt-in only: PARTNER_REVIEW_LIVE_TEST=1 with an explicitly authorized test recipient.');
    }
    $recipient = config('services.whatsapp.agency_review_test_recipient');
    expect($recipient)->toBeString()->not->toBeEmpty();
    expect(config('services.whatsapp.agency_review_mode'))->toBe('live');
    Queue::fake();
    Http::record();
    $partner = Partner::factory()->create([
        'type' => 'travel', 'partner_account_id' => PartnerAccount::factory(),
        'name' => 'DEMO WhatsApp '.$action, 'phone' => Partner::normalizePhone($recipient),
        'status' => 'pending', 'application_version' => 1,
    ]);
    $workflow = app(PartnerApplicationWorkflow::class);
    $review = $workflow->decide($partner, User::factory()->create(['role' => 'admin']), $action, [
        'application_version' => 1,
        'rejection_reason' => 'DEMO: test review, not a real rejection.',
        'requested_changes' => [['field' => 'business_address', 'message' => 'DEMO: please include your office number.']],
    ]);
    $job = new SendPartnerReviewNotification($review->id);
    $job->handle(app(WhatsAppService::class), $workflow);
    $job->handle(app(WhatsAppService::class), $workflow);
    Http::assertSentCount(1);
    expect($review->fresh()->notification_status)->toBe('sent')
        ->and($review->fresh()->notification_attempts)->toBe(1);
})->with(['request_changes', 'reject', 'approve']);
