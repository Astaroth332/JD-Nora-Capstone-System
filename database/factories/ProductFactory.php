<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_name' => fake()->words(3, true),
            'brand' => fake()->company(),
            'category' => fake()->randomElement([
                'Solar Panels',
                'Electrical',
                'Plumbing',
                'Civil & Structural',
                'Hardware',
            ]),
            'img_path' => null,
            'unit_price' => fake()->randomFloat(2, 50, 25000),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the product is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
