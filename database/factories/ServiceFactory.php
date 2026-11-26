<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_name' => fake()->words(3, true),
            'short_description' => fake()->sentence(),
            'long_description' => fake()->paragraph(),
            'is_active' => true,
            'image_path' => null,
        ];
    }
}
