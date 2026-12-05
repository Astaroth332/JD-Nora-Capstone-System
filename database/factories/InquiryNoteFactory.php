<?php

namespace Database\Factories;

use App\Models\Inquiry;
use App\Models\InquiryNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InquiryNote>
 */
class InquiryNoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inquiry_id' => Inquiry::factory(),
            'appointment_id' => null,
            'user_id' => User::factory(),
            'note' => fake()->sentence(),
        ];
    }
}
