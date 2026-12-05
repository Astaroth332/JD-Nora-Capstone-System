<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Inquiry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Inquiry>
 */
class InquiryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'city' => fake()->randomElement(['Morong', 'Baras', 'Tanay', 'Teresa', 'Antipolo']),
            'job_description' => fake()->sentence(),
            'first_date_choice' => now()->addDays(2)->toDateString(),
            'second_date_choice' => now()->addDays(3)->toDateString(),
            'preferred_time' => 'morning',
            'status' => 'pending',
        ];
    }
}
