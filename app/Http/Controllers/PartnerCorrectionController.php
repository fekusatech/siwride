<?php

namespace App\Http\Controllers;

use App\Http\Requests\CorrectPartnerApplicationRequest;
use App\Models\Partner;
use App\Services\PartnerApplicationWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PartnerCorrectionController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        $partner = $request->user('partner')->application;
        if (! $partner?->isAgencyApplication() || $partner->status !== Partner::STATUS_CHANGES_REQUESTED) {
            return redirect()->route('agent.application');
        }

        return Inertia::render('Public/PartnerPortal', ['account' => $request->user('partner')->only(['id', 'name', 'email']), 'application' => [...$partner->only(['id', 'name', 'application_version', 'requested_changes', 'phone', 'contact_name', 'business_address', 'operating_city']), 'values' => collect(array_column($partner->requested_changes, 'field'))->mapWithKeys(fn (string $field): array => [$field => in_array($field, PartnerApplicationWorkflow::DOCUMENTS, true) ? null : $partner->{$field}]), 'status' => $partner->status, 'submitted_at' => $partner->submitted_at, 'created_at' => $partner->created_at, 'approved_at' => null, 'rejection_reason' => null, 'email' => $partner->email, 'submitted_documents' => collect(PartnerApplicationWorkflow::DOCUMENTS)->mapWithKeys(fn (string $field): array => [$field => filled($partner->{$field})])], 'canUseFeatures' => false, 'feature' => null, 'section' => 'corrections', 'correctionFields' => PartnerApplicationWorkflow::FIELDS]);
    }

    public function update(CorrectPartnerApplicationRequest $request, PartnerApplicationWorkflow $workflow): RedirectResponse
    {
        $workflow->correct($request->user('partner'), $request->validated());

        return redirect()->route('agent.application')->with('success', 'Your corrections have been submitted for review.');
    }
}
