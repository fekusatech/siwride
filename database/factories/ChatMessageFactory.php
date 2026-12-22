<?php

namespace Database\Factories;

use App\Models\ChatConversation;
use Illuminate\Database\Eloquent\Factories\Factory;

class ChatMessageFactory extends Factory
{
    public function definition(): array
    {
        return ['conversation_id' => ChatConversation::factory(), 'role' => 'visitor', 'body' => fake()->sentence()];
    }
}
