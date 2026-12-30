<?php

namespace Database\Seeders;

use App\Models\Landing;
use App\Models\Lead;
use Illuminate\Database\Seeder;

class LeadSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $landing = Landing::query()->where('slug', 'chondrodox-si-demo')->firstOrFail();
        Lead::query()->firstOrCreate(['landing_id' => $landing->id, 'subid' => 'local-demo'], [
            'offer_id' => $landing->offer_id,
            'name' => 'Demo Customer',
            'phone' => '+38640123456',
            'ip' => '127.0.0.1',
            'status' => 'pending',
            'attempts' => 0,
            'extra_data' => ['demo' => true],
        ]);
    }
}
