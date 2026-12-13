<?php

namespace App\Http\Requests;

use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RejectPartnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['rejection_reason' => [Rule::requiredIf($this->route('partner')->type === Partner::TYPE_TRAVEL), 'nullable', 'string', 'max:2000']];
    }
}
