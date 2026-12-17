<?php

namespace App\Http\Requests;

use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePartnerApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('partner') !== null && ! $this->user('partner')->application()->exists();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->phone) && mb_strlen($this->phone) <= 50 && preg_match('/^\+?[0-9][0-9 ().-]*$/D', trim($this->phone))) {
            $this->merge(['phone' => Partner::normalizePhone($this->phone)]);
        }
        $this->merge(['email' => $this->user('partner')?->email]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::applicationRules();
    }

    public static function applicationRules(?Partner $partner = null): array
    {
        $document = ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:5120'];

        return [
            'type' => ['bail', 'required', 'string', Rule::in([Partner::TYPE_TRAVEL])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', Rule::unique(Partner::class)->ignore($partner?->id)],
            'phone' => ['bail', 'required', 'string', 'max:50', 'regex:/^[1-9][0-9]{7,14}$/', Rule::unique(Partner::class)->ignore($partner?->id), function (string $attribute, mixed $value, \Closure $fail) use ($partner): void {
                // ponytail: Scan legacy phone formats for now; add an indexed normalized column when partner volume grows.
                foreach (Partner::select('phone')->when($partner, fn ($query) => $query->whereKeyNot($partner->id))->cursor() as $existing) {
                    if (Partner::normalizePhone($existing->phone) === $value) {
                        $fail('Nomor WhatsApp sudah terdaftar.');
                        break;
                    }
                }
            }],
            'description' => ['nullable', 'string', 'max:2000'],
            'contact_name' => ['required', 'string', 'max:255'],
            'business_address' => ['required', 'string', 'max:2000'],
            'operating_city' => ['required', 'string', 'max:255'],
            'nik' => ['required', 'string', 'digits:16'],
            'nib' => ['required', 'string', 'digits:13'],
            'npwp' => ['required', 'string', 'regex:/^(?:[0-9]{15}|[0-9]{16})$/'],
            'nik_image' => $document,
            'nib_document' => $document,
            'npwp_document' => $document,
        ];
    }
}
