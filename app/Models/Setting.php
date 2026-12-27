<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const BOOKING_EMAIL_RULES = ['required', 'array', 'list', 'min:1', 'max:100'];

    public const BOOKING_EMAIL_RULE = ['required', 'string', 'email:rfc', 'max:254', 'distinct:ignore_case'];

    /** @return list<string> */
    public static function bookingNotificationEmails(): array
    {
        $value = static::getValue('booking_notification_emails');

        return $value === null ? ['info.siwride@gmail.com'] : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    protected $fillable = [
        'setting_key',
        'setting_value',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $value = static::query()
            ->where('setting_key', $key)
            ->value('setting_value');

        if (in_array($value, ['0', 0, 'false', false], true) && in_array($key, ['logo'], true)) {
            return $default;
        }

        return $value ?? $default;
    }

    public static function setValue(string $key, mixed $value): void
    {
        if (in_array($key, ['logo'], true) && (blank($value) || $value === false)) {
            $value = null;
        }

        static::query()->updateOrCreate(
            ['setting_key' => $key],
            ['setting_value' => $value]
        );
    }

    public static function values(array $defaults = []): array
    {
        $values = array_merge(
            $defaults,
            static::query()->pluck('setting_value', 'setting_key')->toArray()
        );

        foreach (['logo'] as $key) {
            if (in_array($values[$key] ?? null, ['0', 0, 'false', false], true)) {
                $values[$key] = null;
            }
        }

        return $values;
    }
}
