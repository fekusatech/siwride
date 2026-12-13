<?php

namespace App\Http\Requests;

use App\Models\Partner;
use App\Models\PartnerAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PartnerAccountAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! auth('partner')->check();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['email' => ['bail', 'required', 'string', 'email', 'max:255']];
        if ($this->routeIs('agent.password.email')) {
            return $rules;
        }
        $rules['password'] = ['bail', 'required', 'string', 'max:128', 'not_regex:/\x00/', function (string $attribute, mixed $value, \Closure $fail): void {
            if (config('hashing.driver', 'bcrypt') === 'bcrypt' && strlen($value) > 72) {
                $fail('Kata sandi maksimal 72 byte.');
            }
        }];
        if ($this->routeIs('agent.register.store', 'agent.password.update')) {
            $rules['password'] = [...$rules['password'], Password::default(), 'confirmed'];
            $rules['password_confirmation'] = ['required', 'string', 'max:128'];
        }
        if ($this->routeIs('agent.register.store')) {
            $rules['name'] = ['required', 'string', 'max:255'];
            $rules['email'][] = Rule::unique(PartnerAccount::class);
            $rules['email'][] = Rule::unique(Partner::class);
        }
        if ($this->routeIs('agent.password.update')) {
            $rules['token'] = ['required', 'string', 'max:255'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.unique' => 'Email sudah terdaftar. Silakan masuk atau gunakan lupa kata sandi.'];
    }
}
