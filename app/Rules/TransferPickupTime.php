<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class TransferPickupTime implements ValidationRule
{
    public function __construct(private readonly mixed $date) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($this->date) || ! is_string($value)) {
            return;
        }

        $parts = date_parse($this->date);
        if ($parts['error_count'] || $parts['warning_count'] || ! $parts['year'] || ! $parts['month'] || ! $parts['day']) {
            return;
        }

        $now = now()->startOfMinute();
        $selectedDate = sprintf('%04d-%02d-%02d', $parts['year'], $parts['month'], $parts['day']);
        if ($selectedDate < $now->toDateString()) {
            return;
        }

        $strictMinimum = $now->addMinutes(30);
        $remainder = $strictMinimum->minute % 5;
        if ($remainder !== 0) {
            $strictMinimum = $strictMinimum->addMinutes(5 - $remainder);
        }

        $effectiveMinimum = $strictMinimum->subMinutes(10);
        if ("{$selectedDate} {$value}" < $effectiveMinimum->format('Y-m-d H:i')) {
            $earliest = $strictMinimum->format('M j, h:i A');
            $fail("Pickup time must be at least 30 minutes from now. Earliest pickup is {$earliest}.");
        }
    }
}
