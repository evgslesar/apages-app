<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class StageOneSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Stage One sample data may only be seeded locally or in tests.');
        }

        $this->call([
            VerticalSeeder::class,
            AffiliateNetworkSeeder::class,
            OfferSeeder::class,
            ComponentSeeder::class,
            StorySeeder::class,
            LandingSeeder::class,
            LeadSeeder::class,
        ]);

        if (app()->isLocal() && ! User::query()->where('email', 'admin@apages.local')->exists()) {
            $password = Str::password(24);
            $admin = new User;
            $admin->forceFill([
                'name' => 'Administrator',
                'email' => 'admin@apages.local',
                'password' => $password,
                'is_admin' => true,
            ])->save();
            $this->command?->info('Local administrator: admin@apages.local');
            $this->command?->warn('Generated password (shown only once): '.$password);
        }
    }
}
