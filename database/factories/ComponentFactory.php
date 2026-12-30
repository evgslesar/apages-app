<?php

namespace Database\Factories;

use App\Models\Component;
use App\Models\Vertical;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Component>
 */
class ComponentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vertical_id' => Vertical::factory(),
            'name' => fake()->words(2, true),
            'type' => 'header',
            'html_code' => '<header class="p-4">{{product_name}}</header>',
            'is_active' => true,
        ];
    }

    public function universal(): static
    {
        return $this->state(fn (array $attributes): array => ['vertical_id' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }
}
