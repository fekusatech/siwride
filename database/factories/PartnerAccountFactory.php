<?php

namespace Database\Factories;

use App\Models\PartnerAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<PartnerAccount> */
class PartnerAccountFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'password' => Hash::make('TravelSecret2026!')];
    }
}
