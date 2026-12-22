<?php

namespace App\Services\Chat;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class ChatSettings
{
    public const DEFAULTS = [
        'chat_enabled' => false,
        'chat_web_enabled' => true,
        'chat_app_enabled' => true,
        'chat_ai_enabled' => true,
        'chat_provider' => 'groq',
        'chat_model' => 'openai/gpt-oss-20b',
        'chat_effort' => 'low',
        'chat_fallback_enabled' => true,
        'chat_fallback_provider' => 'groq',
        'chat_fallback_model' => 'openai/gpt-oss-120b',
        'chat_custom_knowledge' => '',
        'chat_daily_budget_usd' => 10,
        'chat_business_hours' => ['start' => '08:00', 'end' => '22:00'],
        'chat_handover_timeout_min' => 5,
        'chat_welcome_en' => 'Hi! I am Siwride’s AI assistant. How can I help with your Bali trip?',
        'chat_welcome_id' => 'Halo! Saya asisten AI Siwride. Ada yang bisa saya bantu untuk perjalanan Anda di Bali?',
        'chat_quick_questions' => [
            'en' => ['How much is an airport transfer?', 'What vehicles are available?', 'How do I check my booking?', 'Can I talk to your team?'],
            'id' => ['Berapa harga transfer bandara?', 'Mobil apa yang tersedia?', 'Bagaimana cek booking saya?', 'Bisa bicara dengan tim Siwride?'],
        ],
        'chat_extra_instructions' => '',
        'chat_notify_whatsapp_group' => true,
        'chat_retention_days' => 180,
        'chat_quick_replies' => ['en' => [], 'id' => []],
    ];

    public function all(): array
    {
        $settings = array_replace(self::DEFAULTS, Setting::query()->whereIn('setting_key', array_keys(self::DEFAULTS))->pluck('setting_value', 'setting_key')->all());
        foreach (self::DEFAULTS as $key => $default) {
            $value = $settings[$key] ?? $default;
            $settings[$key] = match (true) {
                is_bool($default) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                is_int($default) => is_numeric($value) ? ($key === 'chat_daily_budget_usd' ? (float) $value : (int) $value) : $default,
                is_array($default) => is_array($value) ? $value : (json_decode((string) $value, true) ?: $default),
                default => (string) $value,
            };
        }

        if ($settings['chat_provider'] === 'groq' && in_array($settings['chat_model'], ['llama-3.3-70b-versatile', 'llama-3.1-8b-instant'], true)) {
            $settings['chat_model'] = self::DEFAULTS['chat_model'];
        }

        return $settings;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function providerModels(): array
    {
        return collect(config('services.chat.model_prices'))->map(fn (array $prices): array => array_keys($prices))->all();
    }

    public function credential(string $provider): ?string
    {
        $stored = DB::table('chat_provider_credentials')->where('provider', $provider)->value('encrypted_key');

        return $stored ? Crypt::decryptString($stored) : config('services.'.$provider.'.key');
    }

    public function storeCredential(string $provider, string $key): void
    {
        DB::table('chat_provider_credentials')->upsert([
            'provider' => $provider,
            'encrypted_key' => Crypt::encryptString($key),
        ], ['provider'], ['encrypted_key']);
    }

    public function adminOnline(): bool
    {
        return Cache::has('chat:admin-online') && $this->withinHours();
    }

    public function withinHours(): bool
    {
        $hours = $this->get('chat_business_hours');
        $time = now('Asia/Makassar')->format('H:i');
        $start = $hours['start'] ?? '08:00';
        $end = $hours['end'] ?? '22:00';

        return $start <= $end ? $time >= $start && $time < $end : $time >= $start || $time < $end;
    }
}
