<?php

namespace App\Http\Requests;

use App\Services\PartnerApplicationWorkflow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewPartnerApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        if (! $this->route('partner')?->isAgencyApplication()) {
            return $this->routeIs('admin.partners.reject') ? ['rejection_reason' => [Rule::requiredIf($this->route('partner')?->type === 'travel'), 'nullable', 'string', 'max:2000']] : [];
        }
        $changes = $this->routeIs('admin.agency-applications.request-changes');
        $reject = $this->routeIs('admin.partners.reject');
        $note = $this->routeIs('admin.agency-applications.notes');

        return [
            'application_version' => ['required', 'integer', 'min:1'],
            'rejection_reason' => [$reject ? 'required' : 'prohibited', 'string', 'max:2000'],
            'note' => [$note ? 'required' : 'prohibited', 'string', 'max:2000'],
            'requested_changes' => [$changes ? 'required' : 'prohibited', 'array', 'min:1', 'max:12'],
            'requested_changes.*.field' => ['required', Rule::in(array_keys(PartnerApplicationWorkflow::FIELDS)), 'distinct'],
            'requested_changes.*.message' => ['required', 'string', 'max:2000'],
            'requested_changes.*' => ['array:field,message'],
        ];
    }
}
