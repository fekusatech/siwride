<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewPartnerApplicationRequest;
use App\Models\Partner;
use App\Models\PartnerApplicationReview;
use App\Services\PartnerApplicationWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class AgencyApplicationController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate(['status' => ['nullable', 'in:pending,changes_requested,rejected,active'], 'search' => ['nullable', 'string', 'max:255']]);
        $base = Partner::where('type', 'travel')->whereNotNull('partner_account_id');
        $counts = (clone $base)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $partners = $base->with('account:id,name,email')->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))->when($filters['search'] ?? null, function ($query, $search): void {
            $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->orWhereHas('account', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            });
        })->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByRaw('COALESCE(submitted_at, created_at) ASC')->orderBy('id')->paginate(15)->withQueryString()->through(fn (Partner $partner): array => [...$partner->only(['id', 'name', 'email', 'phone', 'operating_city', 'status', 'application_version', 'submitted_at', 'created_at']), 'account' => $partner->account?->only(['name', 'email'])]);

        return Inertia::render('Admin/AgencyApplications/Index', ['applications' => $partners, 'filters' => ['status' => $filters['status'] ?? '', 'search' => $filters['search'] ?? ''], 'counts' => $counts]);
    }

    public function show(Partner $partner): Response
    {
        abort_unless($partner->isAgencyApplication(), 404);
        $partner->load(['account:id,name,email', 'reviews' => fn ($query) => $query->with(['admin:id,firstname,lastname', 'account:id,name'])->latest('id')]);
        $documents = collect(PartnerApplicationWorkflow::DOCUMENTS)->map(function (string $field) use ($partner): array {
            $path = $partner->{$field};
            $exists = false;
            $mime = null;
            try {
                $disk = Storage::disk('local');
                if ($path && $disk->exists($path)) {
                    $stream = $disk->readStream($path);
                    if (is_resource($stream)) {
                        try {
                            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer(fread($stream, 8192)) ?: null;
                            $exists = in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true);
                        } finally {
                            fclose($stream);
                        }
                    }
                }
            } catch (\Throwable $exception) {
                report($exception);
            }

            return ['field' => $field, 'exists' => (bool) $exists, 'mime' => $exists ? $mime : null];
        });

        $latestDecisionId = $partner->reviews->whereNotNull('notification_status')->max('id');

        return Inertia::render('Admin/AgencyApplications/Show', ['application' => [...$partner->only(['id', 'name', 'email', 'phone', 'contact_name', 'business_address', 'operating_city', 'description', 'nib', 'nik', 'npwp', 'status', 'application_version', 'submitted_at', 'created_at', 'approved_at', 'requested_changes', 'rejection_reason']), 'account' => $partner->account?->only(['name', 'email'])], 'documents' => $documents, 'fields' => PartnerApplicationWorkflow::FIELDS, 'reviews' => $partner->reviews->map(fn (PartnerApplicationReview $review): array => [...$review->only(['id', 'application_version', 'action', 'from_status', 'to_status', 'reason', 'requested_changes', 'changed_fields', 'created_at', 'notification_status', 'notification_attempts', 'notification_error', 'notified_at']), 'actor' => $review->admin?->name ?? $review->account?->name ?? 'Former account', 'can_retry' => $review->notification_status === 'failed' && $review->id === $latestDecisionId && $review->application_version === $partner->application_version && $review->to_status === $partner->status])]);
    }

    public function requestChanges(ReviewPartnerApplicationRequest $request, Partner $partner, PartnerApplicationWorkflow $workflow): RedirectResponse
    {
        $workflow->decide($partner, $request->user(), 'request_changes', $request->validated());

        return back()->with('success', 'Corrections requested. Notification delivery is tracked below.');
    }

    public function note(ReviewPartnerApplicationRequest $request, Partner $partner, PartnerApplicationWorkflow $workflow): RedirectResponse
    {
        $workflow->decide($partner, $request->user(), 'note', $request->validated());

        return back()->with('success', 'Internal note added.');
    }

    public function retry(Partner $partner, PartnerApplicationReview $review, PartnerApplicationWorkflow $workflow): RedirectResponse
    {
        $workflow->retry($partner, $review);

        return back()->with('success', 'Notification queued for delivery.');
    }
}
