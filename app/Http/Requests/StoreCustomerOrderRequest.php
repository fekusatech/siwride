<?php

namespace App\Http\Requests;

use App\Rules\TransferPickupTime;
use App\Rules\TransferReturnTime;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('flight_number'))) {
            $this->merge(['flight_number' => strtoupper(trim($this->input('flight_number'))) ?: null]);
        }
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'min:3', 'max:100'],
            'email' => ['required', 'email', 'max:100'],
            'customer_phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9\s\-]*$/'],
            'flight_number' => ['nullable', 'string', 'max:20'],
            'pickup_address' => ['required', 'string', 'min:3', 'max:200'],
            'dropoff_address' => ['required', 'string', 'min:3', 'max:200'],
            'pickup_latitude' => ['required', 'numeric', 'between:-90,90'],
            'pickup_longitude' => ['required', 'numeric', 'between:-180,180'],
            'dropoff_latitude' => ['required', 'numeric', 'between:-90,90'],
            'dropoff_longitude' => ['required', 'numeric', 'between:-180,180'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time' => ['bail', 'required', 'date_format:H:i', new TransferPickupTime($this->input('date'))],
            'passengers' => ['required', 'integer', 'min:1', 'max:50'],
            'vehicle_type' => ['nullable', 'string', 'max:50'],
            'vehicle_category_id' => ['required', 'integer', 'exists:vehicle_categories,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'extra_ids' => ['sometimes', 'array', 'max:50'],
            'extra_ids.*' => ['required', 'string', 'distinct', 'max:100'],
            'create_account' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed', 'required_if_accepted:create_account'],
            'payment_method' => ['nullable', 'string', 'max:50'],
            'trip_type' => ['nullable', 'string', 'in:one_way,round_trip'],
            'return_date' => ['nullable', 'date', 'after_or_equal:date', 'required_if:trip_type,round_trip'],
            'return_time' => [
                'bail', 'nullable', 'date_format:H:i', 'required_if:trip_type,round_trip',
                new TransferReturnTime($this->input('date'), $this->input('time'), $this->input('return_date')),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_name.required' => 'Full name is required.',
            'customer_name.min' => 'Name must be at least 3 characters.',
            'customer_phone.required' => 'Phone number is required.',
            'customer_phone.regex' => 'Please enter a valid phone number.',
            'email.required' => 'Email address is required.',
            'email.email' => 'Please enter a valid email address.',
            'pickup_address.required' => 'Pickup location is required.',
            'dropoff_address.required' => 'Destination is required.',
            'date.required' => 'Pickup date is required.',
            'date.after_or_equal' => 'Pickup date must be today or in the future.',
            'time.required' => 'Pickup time is required.',
            'passengers.required' => 'Number of passengers is required.',
            'password.required_if_accepted' => 'Password is required when creating an account.',
            'password.min' => 'Password must be at least 8 characters.',
            'password.confirmed' => 'Passwords do not match.',
        ];
    }
}
