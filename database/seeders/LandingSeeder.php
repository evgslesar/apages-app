<?php

namespace Database\Seeders;

use App\Models\Component;
use App\Models\Landing;
use App\Models\Offer;
use App\Models\Story;
use Illuminate\Database\Seeder;

class LandingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Landing::query()->firstOrCreate(['slug' => 'chondrodox-si-demo'], [
            'offer_id' => Offer::query()->where('name', 'Chondrodox Slovenia Low Price')->firstOrFail()->id,
            'story_id' => Story::query()->where('name', 'Demo joint story')->firstOrFail()->id,
            'components_map' => [
                'HEADER' => Component::query()->where('name', 'Demo header')->firstOrFail()->id,
                'ORDER_FORM' => Component::query()->where('name', 'Demo order form')->firstOrFail()->id,
            ],
            'loading_mode' => 'chunks_timer',
            'loading_config' => ['delay_ms' => 3000],
            'obfuscation_enabled' => false,
        ]);
    }
}
