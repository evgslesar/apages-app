<?php

namespace Database\Seeders;

use App\Models\Component;
use App\Models\Vertical;
use Illuminate\Database\Seeder;

class ComponentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vertical = Vertical::query()->where('slug', 'joints')->firstOrFail();
        Component::query()->firstOrCreate(['name' => 'Demo header', 'vertical_id' => $vertical->id], [
            'type' => 'header',
            'html_code' => '<header class="p-6 bg-slate-900 text-white">{{product_name}}</header>',
            'is_active' => true,
        ]);
        Component::query()->firstOrCreate(['name' => 'Demo order form', 'vertical_id' => null], [
            'type' => 'order_form',
            'html_code' => '<form data-lead-form class="p-6 space-y-4 bg-white text-slate-900"><p class="text-2xl font-bold">{{price_new}} {{currency}}</p><input type="hidden" name="landing_id" value="{{landing_id}}"><input type="hidden" name="subid" value="{{subid}}"><input name="name" placeholder="Name" autocomplete="name" maxlength="100" class="w-full rounded border p-3"><input name="phone" type="tel" placeholder="Phone" autocomplete="tel" required maxlength="32" class="w-full rounded border p-3"><div class="hidden" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div><button type="submit" class="w-full rounded bg-green-600 p-3 font-bold text-white">Order now</button></form>',
            'is_active' => true,
        ]);
    }
}
