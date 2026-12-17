<?php

namespace App\Http\Requests;

use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CorrectPartnerApplicationRequest extends FormRequest
{
    public function application(): ?Partner
    {
        return $this->user('partner')?->application;
    }

    public function authorize(): bool
    {
        $partner = $this->application();

        return $partner?->isAgencyApplication() && $partner->status === Partner::STATUS_CHANGES_REQUESTED;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->phone) && mb_strlen($this->phone) <= 50 && preg_match('/^\+?[0-9][0-9 ().-]*$/D', trim($this->phone))) {
            $this->merge(['phone' => Partner::normalizePhone($this->phone)]);
        }
    }

    public function rules(): array
    {
        $partner = $this->application();
        $fields = array_column($partner?->requested_changes ?? [], 'field');

        return ['application_version' => ['required', 'integer', 'min:1'], ...array_intersect_key(StorePartnerApplicationRequest::applicationRules($partner), array_flip($fields))];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $allowed = ['application_version', '_token', '_method', ...array_column($this->application()?->requested_changes ?? [], 'field')];
            foreach (array_diff(array_keys($this->all()), $allowed) as $field) {
                $validator->errors()->add($field, 'This field was not requested for correction.');
            }
        }];
    }
}
