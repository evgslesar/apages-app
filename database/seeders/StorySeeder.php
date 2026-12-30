<?php

namespace Database\Seeders;

use App\Models\Story;
use App\Models\Vertical;
use Illuminate\Database\Seeder;

class StorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vertical = Vertical::query()->where('slug', 'joints')->firstOrFail();
        Story::query()->firstOrCreate(['name' => 'Demo joint story', 'vertical_id' => $vertical->id], [
            'title' => 'Chondrodox demo story',
            'meta_description' => 'Local test content for the landing assembly workflow.',
            'content' => '[[HEADER]]<main class="max-w-3xl mx-auto p-6"><h1 class="text-3xl font-bold mb-4">{{product_name}}</h1><div class="p-6 bg-red-600 text-white text-2xl font-bold">Test {{price_new}} {{currency}}</div><p class="mt-4">Example content dated {{current_date}}.</p></main>[[CHUNK]]<div class="p-6 bg-green-600 text-white mt-4 text-xl">The second chunk has loaded!</div><p class="mt-4">Old price: {{price_old}} {{currency}}. New price: {{price_new}} {{currency}}.</p>[[ORDER_FORM]]',
            'is_active' => true,
        ]);
        Story::query()->firstOrCreate(['name' => 'Demo whitepage', 'vertical_id' => $vertical->id], [
            'title' => 'General joint wellness',
            'content' => '<main class="p-6"><h1>General wellness information</h1><p>Local whitepage test content.</p></main>',
            'is_active' => true,
        ]);
    }
}
