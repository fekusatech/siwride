<?php

namespace App\Jobs;

use App\Models\Partner;
use App\Models\PartnerApplicationReview;
use App\Services\PartnerApplicationWorkflow;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendPartnerReviewNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public bool $failOnTimeout = true;

    public function __construct(public int $reviewId) {}

    public function handle(WhatsAppService $whatsapp, PartnerApplicationWorkflow $workflow): void
    {
        $event = PartnerApplicationReview::find($this->reviewId);
        if (! $event) {
            return;
        }
        DB::transaction(function () use ($event, $whatsapp, $workflow): void {
            $partner = Partner::whereKey($event->partner_id)->lockForUpdate()->firstOrFail();
            $event = PartnerApplicationReview::whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($event->notification_status !== 'pending') {
                return;
            }
            if (! $workflow->isCurrent($partner, $event)) {
                $event->update(['notification_status' => 'skipped']);

                return;
            }
            $mode = config('services.whatsapp.agency_review_mode');
            $allowedRecipient = Partner::normalizePhone((string) config('services.whatsapp.agency_review_test_recipient'));
            if ($mode !== 'live' || (app()->environment(['local', 'testing']) && ($allowedRecipient === '' || $allowedRecipient !== Partner::normalizePhone($partner->phone)))) {
                $event->update(['notification_status' => 'skipped', 'notification_error' => $mode === 'log' ? 'Local log mode: no WhatsApp message was sent.' : 'Notification disabled: mode or test recipient is not allowed.']);
                Log::info('Agency review notification skipped.', ['review_id' => $event->id, 'mode' => $mode]);

                return;
            }
            $event->increment('notification_attempts');
            $text = match ($event->to_status) {
                'active' => 'Your travel agency application has been approved. Agency features still under development will be marked as coming soon.', 'rejected' => 'Your travel agency application was not approved. Read the review feedback in your portal.', 'changes_requested' => 'Your travel agency application needs corrections. Open your portal to see which details or documents to update.'
            };
            $response = null;
            try {
                $response = $whatsapp->sendPrivateMessage($partner->phone, "Hello,\n\n".(app()->environment(['local', 'testing']) ? "[SIWRIDE LOCAL TEST — dummy agency application]\n" : '').$text."\n\n".route('agent.application'));
                $sent = $response?->successful() === true;
            } catch (\Throwable $exception) {
                report($exception);
                $sent = false;
            }
            $event->update(['notification_status' => $sent ? 'sent' : 'failed', 'notified_at' => $sent ? now() : null, 'notification_error' => $sent ? null : ($response ? 'WhatsApp provider rejected the request (HTTP '.$response->status().'). Please retry.' : 'WhatsApp delivery failed. Please retry.')]);
        });
    }

    public function failed(?\Throwable $exception): void
    {
        PartnerApplicationReview::whereKey($this->reviewId)->where('notification_status', 'pending')->update(['notification_status' => 'failed', 'notification_error' => 'Notification job failed. Please retry.']);
    }
}
