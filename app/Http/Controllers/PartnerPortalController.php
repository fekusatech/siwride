<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PartnerPortalController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->page($request);
    }

    public function application(Request $request): Response
    {
        return $this->page($request);
    }

    public function feature(Request $request, string $feature): Response
    {
        abort_unless(in_array($feature, ['orders', 'services', 'team', 'reports'], true), 404);

        return $this->page($request, $feature);
    }

    private function page(Request $request, ?string $feature = null): Response
    {
        $account = $request->user('partner');
        $application = $account->application()->first();

        return Inertia::render('Public/PartnerPortal', [
            'account' => $account->only(['id', 'name', 'email']),
            'application' => $application?->only(['id', 'name', 'contact_name', 'email', 'phone', 'business_address', 'operating_city', 'status', 'created_at', 'approved_at', 'rejection_reason', 'requested_changes', 'application_version', 'submitted_at']),
            'reviewHistory' => $application?->reviews()->where('action', '!=', 'note')->latest('id')->get(['id', 'action', 'application_version', 'from_status', 'to_status', 'reason', 'requested_changes', 'changed_fields', 'created_at']) ?? [],
            'canUseFeatures' => $application?->isActive() ?? false,
            'feature' => $feature,
            'section' => $request->routeIs('agent.application') ? 'application' : 'overview',
        ]);
    }
}
