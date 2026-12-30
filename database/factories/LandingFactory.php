<?php

namespace Database\Factories;

use App\Models\Landing;
use App\Models\Offer;
use App\Models\Story;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Landing>
 */
class LandingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'offer_id' => Offer::factory(),
            'story_id' => fn (array $attributes): int => Story::factory()->create([
                'vertical_id' => Offer::query()->whereKey((int) $attributes['offer_id'])->value('vertical_id'),
            ])->id,
            'components_map' => [],
            'slug' => fake()->unique()->slug(),
            'loading_mode' => 'instant',
            'obfuscation_enabled' => false,
        ];
    }
}
