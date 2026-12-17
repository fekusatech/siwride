<?php

namespace Database\Factories;

use App\Models\Partner;
use App\Models\PartnerApplicationReview;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PartnerApplicationReview> */
class PartnerApplicationReviewFactory extends Factory
{
    public function definition(): array
    {
        return ['partner_id' => Partner::factory(), 'application_version' => 1, 'action' => 'submitted', 'from_status' => null, 'to_status' => 'pending'];
    }
}
