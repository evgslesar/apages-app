<?php

namespace Database\Seeders;

use App\Models\AffiliateNetwork;
use App\Models\Offer;
use App\Models\Vertical;
use Illuminate\Database\Seeder;

class OfferSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Offer::query()->firstOrCreate(['name' => 'Chondrodox Slovenia Low Price'], [
            'vertical_id' => Vertical::query()->where('slug', 'joints')->firstOrFail()->id,
            'affiliate_network_id' => AffiliateNetwork::query()->where('name', 'TestNetwork')->firstOrFail()->id,
            'product_name' => 'Chondrodox',
            'geo' => 'SI',
            'language' => 'sl',
            'currency' => 'EUR',
            'price_old' => '59.90',
            'price_new' => '29.90',
            'network_config' => [],
        ]);
    }
}
