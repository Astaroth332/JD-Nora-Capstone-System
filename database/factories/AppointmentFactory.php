<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Inquiry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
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
            'inquiry_id' => Inquiry::factory(),
            'user_id' => null,
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'status' => 'pending',
            'booking_source' => 'fallback',
            'ai_reasoning' => null,
        ];
    }

    /**
     * Indicate that the appointment could not be auto-scheduled and awaits client slot selection.
     */
    public function unassigned(): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => null,
            'scheduled_date' => null,
            'start_time' => null,
            'end_time' => null,
            'status' => 'unassigned',
        ]);
    }
}
