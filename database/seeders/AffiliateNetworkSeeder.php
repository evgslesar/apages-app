<?php

namespace Database\Seeders;

use App\Models\AffiliateNetwork;
use Illuminate\Database\Seeder;

class AffiliateNetworkSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        AffiliateNetwork::query()->firstOrCreate(['name' => 'TestNetwork'], [
            'driver' => 'webhook',
            'config' => [],
            'is_active' => true,
        ]);
    }
}
