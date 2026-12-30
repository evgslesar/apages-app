<?php

namespace Database\Factories;

use App\Models\AffiliateNetwork;
use App\Models\Offer;
use App\Models\Vertical;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Offer>
 */
class OfferFactory extends Factory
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
            'affiliate_network_id' => AffiliateNetwork::factory(),
            'name' => fake()->words(3, true),
            'product_name' => fake()->word(),
            'geo' => 'SI',
            'language' => 'sl',
            'currency' => 'EUR',
            'price_old' => '59.90',
            'price_new' => '29.90',
            'network_config' => [],
        ];
    }
}
