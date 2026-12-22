<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ChatConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'channel' => 'web', 'visitor_token_hash' => hash('sha256', random_bytes(32)),
            'status' => 'ai', 'locale' => 'en', 'last_message_at' => now(),
        ];
    }
}
