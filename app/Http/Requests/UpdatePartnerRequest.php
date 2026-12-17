<?php

namespace App\Http\Requests;

use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePartnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true && ! $this->route('partner')->isAgencyApplication();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $partner = $this->route('partner');

        return [
            'type' => ['required', Rule::in(['travel', 'guide'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(Partner::class)->ignore($partner->id)],
            'phone' => ['required', 'string', 'max:50', Rule::unique(Partner::class)->ignore($partner->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'status' => ['required', Rule::in(['pending', 'active', 'rejected'])],
            'rejection_reason' => [Rule::requiredIf($this->input('status') === 'rejected' && ($partner->type === Partner::TYPE_TRAVEL || $this->input('type') === Partner::TYPE_TRAVEL)), 'nullable', 'string', 'max:2000'],
        ];
    }
}
