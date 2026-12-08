<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TransferReturnTime implements ValidationRule
{
    public function __construct(
        private readonly mixed $pickupDate,
        private readonly mixed $pickupTime,
        private readonly mixed $returnDate,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! is_string($this->pickupDate)
            || ! is_string($this->returnDate) || ! is_string($this->pickupTime)
            || ! preg_match('/^(\d{2}):(\d{2})$/D', $this->pickupTime, $parts)
            || $this->pickupDate !== $this->returnDate) {
            return;
        }

        $minutes = min(23 * 60 + 59, (int) $parts[1] * 60 + (int) $parts[2] + 180);
        $earliest = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);

        if ($value < $earliest) {
            $fail("Return time must be at least {$earliest}.");
        }
    }
}
