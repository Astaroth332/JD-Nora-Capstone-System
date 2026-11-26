<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_name' => fake()->company(),
            'service_id' => Service::factory(),
            'phone_number' => '09'.fake()->numerify('#########'),
            'contact_person' => fake()->name(),
            'email' => fake()->unique()->companyEmail(),
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the supplier is a general / multi-service supplier.
     */
    public function general(): static
    {
        return $this->state(fn (array $attributes): array => [
            'service_id' => null,
        ]);
    }

    /**
     * Indicate that the supplier is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
