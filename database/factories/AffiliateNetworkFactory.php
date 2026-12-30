<?php

namespace Database\Factories;

use App\Models\AffiliateNetwork;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AffiliateNetwork>
 */
class AffiliateNetworkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'driver' => 'webhook',
            'config' => [],
            'is_active' => true,
        ];
    }
}
