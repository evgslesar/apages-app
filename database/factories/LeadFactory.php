<?php

namespace Database\Factories;

use App\Models\Landing;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'landing_id' => Landing::factory(),
            'offer_id' => fn (array $attributes): int => (int) Landing::query()->whereKey((int) $attributes['landing_id'])->value('offer_id'),
            'name' => fake()->name(),
            'phone' => '+38640123456',
            'ip' => fake()->ipv4(),
            'user_agent' => 'StageOneTest',
            'subid' => fake()->uuid(),
            'extra_data' => [],
            'status' => 'pending',
            'network_response' => [],
            'attempts' => 0,
        ];
    }
}
