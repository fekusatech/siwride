<?php

namespace App\Http\Requests;

use App\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StorePartnerApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->phone) && mb_strlen($this->phone) <= 50 && preg_match('/^\+?[0-9][0-9 ().-]*$/D', trim($this->phone))) {
            $this->merge(['phone' => Partner::normalizePhone($this->phone)]);
        }
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $document = ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:5120'];

        return [
            'type' => ['bail', 'required', 'string', Rule::in([Partner::TYPE_TRAVEL])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', Rule::unique(Partner::class)],
            'phone' => ['bail', 'required', 'string', 'max:50', 'regex:/^[1-9][0-9]{7,14}$/', Rule::unique(Partner::class), function (string $attribute, mixed $value, \Closure $fail): void {
                // ponytail: Scan legacy phone formats for now; add an indexed normalized column when partner volume grows.
                foreach (Partner::select('phone')->cursor() as $partner) {
                    if (Partner::normalizePhone($partner->phone) === $value) {
                        $fail('Nomor WhatsApp sudah terdaftar.');
                        break;
                    }
                }
            }],
            'password' => ['bail', 'required', 'string', 'not_regex:/\x00/', function (string $attribute, mixed $value, \Closure $fail): void {
                if (config('hashing.driver', 'bcrypt') === 'bcrypt' && strlen($value) > 72) {
                    $fail('Kata sandi maksimal 72 byte; karakter khusus dapat memakai lebih dari satu byte.');
                }
            }, Password::default(), 'confirmed'],
            'password_confirmation' => ['required', 'string'],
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
