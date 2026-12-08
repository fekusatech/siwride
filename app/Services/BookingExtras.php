<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Validation\ValidationException;

class BookingExtras
{
    public const DEFAULTS = [
        ['id' => 'english_driver', 'label' => 'English-speaking driver', 'description' => 'A driver with basic English communication ability.', 'price' => 30000],
        ['id' => 'water', 'label' => 'Drinking water', 'description' => 'A bottle of still water (0.5L).', 'price' => 20000],
        ['id' => 'pets', 'label' => 'I am travelling with pets', 'description' => 'Pets must be kept in a carrier. Additional charges may apply.', 'price' => 0],
    ];

    public function available(): array
    {
        $stored = Setting::getValue('booking_extras');

        $extras = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($extras) && array_is_list($extras) ? $extras : self::DEFAULTS;
    }

    public function resolve(array $ids): array
    {
        $available = collect($this->available())->keyBy('id');

        return array_map(function (string $id) use ($available): array {
            $extra = $available->get($id);
            if ($extra === null) {
                throw ValidationException::withMessages(['extra_ids' => 'An extra is no longer available.']);
            }

            return ['label' => $extra['label'], 'price' => (float) $extra['price']];
        }, $ids);
    }
}
