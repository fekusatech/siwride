<?php

namespace App\Services;

use App\Jobs\SendPartnerReviewNotification;
use App\Models\Partner;
use App\Models\PartnerAccount;
use App\Models\PartnerApplicationReview;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PartnerApplicationWorkflow
{
    public const FIELDS = ['name' => 'Business name', 'description' => 'Description', 'business_address' => 'Business address', 'operating_city' => 'Operating city / regency', 'contact_name' => 'Responsible person', 'phone' => 'WhatsApp', 'nib' => 'NIB number', 'nik' => 'Responsible person ID number', 'npwp' => 'NPWP number', 'nib_document' => 'NIB document', 'nik_image' => 'Responsible person ID document', 'npwp_document' => 'NPWP document'];

    public const DOCUMENTS = ['nik_image', 'nib_document', 'npwp_document'];

    public function decide(Partner $partner, User $admin, string $action, array $data): PartnerApplicationReview
    {
        $event = DB::transaction(function () use ($partner, $admin, $action, $data): PartnerApplicationReview {
            $partner = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            abort_unless($partner->isAgencyApplication(), 404);
            $this->version($partner, (int) $data['application_version']);
            if ($action === 'note') {
                return $partner->reviews()->create(['application_version' => $partner->application_version, 'user_id' => $admin->id, 'action' => 'note', 'from_status' => $partner->status, 'to_status' => $partner->status, 'reason' => $data['note']]);
            }
            $allowed = $action === 'request_changes' ? ['pending', 'rejected'] : ['pending'];
            if (! in_array($partner->status, $allowed, true)) {
                throw ValidationException::withMessages(['review' => 'This application has already changed. Reload before making a decision.']);
            }
            $from = $partner->status;
            $status = match ($action) {
                'approve' => 'active','reject' => 'rejected','request_changes' => 'changes_requested'
            };
            $changes = $action === 'request_changes' ? $data['requested_changes'] : null;
            $partner->update(['status' => $status, 'approved_at' => $status === 'active' ? now() : null, 'rejection_reason' => $status === 'rejected' ? $data['rejection_reason'] : null, 'requested_changes' => $changes]);

            return $partner->reviews()->create(['application_version' => $partner->application_version, 'user_id' => $admin->id, 'action' => $action === 'request_changes' && $from === 'rejected' ? 'reopened' : $action, 'from_status' => $from, 'to_status' => $status, 'reason' => $status === 'rejected' ? $data['rejection_reason'] : null, 'requested_changes' => $changes, 'notification_status' => 'pending']);
        });
        if ($event->notification_status === 'pending') {
            $this->dispatch($event);
        }

        return $event;
    }

    public function correct(PartnerAccount $account, array $data): void
    {
        $newFiles = [];
        $oldFiles = [];
        try {
            DB::transaction(function () use ($account, $data, &$newFiles, &$oldFiles): void {
                $partner = $account->application()->lockForUpdate()->firstOrFail();
                abort_unless($partner->isAgencyApplication() && $partner->status === Partner::STATUS_CHANGES_REQUESTED, 403);
                $this->version($partner, (int) $data['application_version']);
                $fields = array_column($partner->requested_changes, 'field');
                if (array_diff(array_keys($data), ['application_version', ...$fields])) {
                    throw ValidationException::withMessages(['review' => 'Only requested fields can be corrected.']);
                }
                $values = [];
                foreach ($fields as $field) {
                    $value = $data[$field] ?? null;
                    if (in_array($field, self::DOCUMENTS, true)) {
                        $path = $this->storeDocument($value, $field);
                        $newFiles[] = $path;
                        if ($partner->{$field}) {
                            $oldFiles[] = $partner->{$field};
                        }
                        $value = $path;
                    }
                    $values[$field] = $value;
                }
                $partner->update([...$values, 'status' => 'pending', 'application_version' => $partner->application_version + 1, 'submitted_at' => now(), 'approved_at' => null, 'requested_changes' => null, 'rejection_reason' => null]);
                $partner->reviews()->create(['application_version' => $partner->application_version, 'partner_account_id' => $account->id, 'action' => 'resubmitted', 'from_status' => 'changes_requested', 'to_status' => 'pending', 'changed_fields' => $fields]);
            });
        } catch (\Throwable $exception) {
            $this->deleteDocuments($newFiles);
            throw $exception;
        }
        $this->deleteDocuments($oldFiles);
    }

    public function storeDocument(UploadedFile $file, string $field): string
    {
        try {
            $path = $file->store('partners/documents', 'local');
            if ($path === false) {
                throw new \RuntimeException('Unable to save the agency document.');
            }

            return $path;
        } catch (\Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([$field => 'Unable to save the document. Please try again.']);
        }
    }

    /** @param list<string> $paths */
    public function deleteDocuments(array $paths): void
    {
        if ($paths === []) {
            return;
        }
        try {
            if (! Storage::disk('local')->delete($paths)) {
                throw new \RuntimeException('Unable to remove superseded agency documents.');
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function retry(Partner $partner, PartnerApplicationReview $review): void
    {
        DB::transaction(function () use ($partner, $review): void {
            $partner = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            $review = PartnerApplicationReview::whereKey($review->id)->lockForUpdate()->firstOrFail();
            abort_unless($partner->isAgencyApplication() && $review->partner_id === $partner->id, 404);
            if ($review->notification_status !== 'failed' || ! $this->isCurrent($partner, $review)) {
                throw ValidationException::withMessages(['review' => 'Only the latest failed notification can be resent.']);
            }
            $review->update(['notification_status' => 'pending', 'notification_error' => null]);
        });
        $this->dispatch($review);
    }

    public function isCurrent(Partner $partner, PartnerApplicationReview $review): bool
    {
        return $partner->application_version === $review->application_version && $partner->status === $review->to_status && (int) $partner->reviews()->whereNotNull('notification_status')->max('id') === $review->id;
    }

    private function dispatch(PartnerApplicationReview $review): void
    {
        try {
            SendPartnerReviewNotification::dispatch($review->id)->afterCommit();
        } catch (\Throwable $exception) {
            $review->update(['notification_status' => 'failed', 'notification_error' => 'Unable to dispatch notification. Please retry.']);
            report($exception);
        }
    }

    private function version(Partner $partner, int $version): void
    {
        if ($partner->application_version !== $version) {
            throw ValidationException::withMessages(['application_version' => 'This application has changed. Reload to review its latest version.']);
        }
    }
}
