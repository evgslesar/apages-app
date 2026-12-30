<?php

namespace Database\Seeders;

use App\Models\AffiliateNetwork;
use App\Models\Component;
use App\Models\Landing;
use App\Models\Offer;
use App\Models\Story;
use App\Models\Vertical;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Imports the «Proctowell DE» landing preserved from the legacy pr0-ct0well1
 * folder into the platform: media, markup components, story and the offer that
 * carries the tracker settings.
 *
 * The seeder is idempotent, so re-running it refreshes the markup and the
 * scripts while keeping the landing id (and therefore the cached chunks).
 */
class ProctowellSeeder extends Seeder
{
    private const CONTENT_DIRECTORY = 'seeders/content/proctowell';

    private const PRODUCT_NAME = 'Proctowell';

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vertical = Vertical::query()->updateOrCreate(
            ['slug' => 'proctology'],
            ['name' => 'Proctology'],
        );

        $network = AffiliateNetwork::query()->updateOrCreate(
            ['name' => 'Proctowell partner'],
            [
                'driver' => 'webhook',
                'config' => [],
                'is_active' => true,
            ],
        );

        $offer = Offer::query()->updateOrCreate(
            ['name' => 'Proctowell Germany'],
            [
                'vertical_id' => $vertical->id,
                'affiliate_network_id' => $network->id,
                'product_name' => self::PRODUCT_NAME,
                'geo' => 'DE',
                'language' => 'de',
                'currency' => 'EUR',
                'price_old' => '78.00',
                'price_new' => '39.00',
                'network_config' => [
                    'external_offer_id' => '736',
                    'flow' => '42995',
                    'cpa_id' => '94',
                ],
                'body_scripts' => $this->content('body-scripts.html'),
            ],
        );

        $components = $this->components($vertical);

        $story = Story::query()->updateOrCreate(
            ['name' => 'Proctowell DE interview', 'vertical_id' => $vertical->id],
            [
                'title' => 'Hämorrhoiden – eine Ursache für Krebstumoren im Enddarm!',
                'meta_description' => 'Interview mit dem leitenden Proktologen über Hämorrhoiden, Komplikationen und die Creme Proctowell.',
                'content' => $this->content('story.html'),
                'is_active' => true,
            ],
        );

        Landing::query()->updateOrCreate(
            ['slug' => 'proctowell-de'],
            [
                'offer_id' => $offer->id,
                'story_id' => $story->id,
                'components_map' => [
                    'HEADER' => $components['header']->id,
                    'ORDER_FORM' => $components['order_form']->id,
                    'COMMENTS' => $components['comments']->id,
                    'CUSTOM' => $components['custom']->id,
                    'FOOTER' => $components['footer']->id,
                ],
                'loading_mode' => 'chunks_timer',
                'loading_config' => ['delay_ms' => 3000],
                'obfuscation_enabled' => true,
            ],
        );

        $this->command?->info('Proctowell landing seeded: /render/proctowell-de');
    }

    /**
     * @return array{header: Component, footer: Component, order_form: Component, comments: Component, custom: Component}
     */
    private function components(Vertical $vertical): array
    {
        $definitions = [
            'header' => ['name' => 'Proctowell header', 'type' => 'header', 'file' => 'header.html'],
            'footer' => ['name' => 'Proctowell footer', 'type' => 'footer', 'file' => 'footer.html'],
            'order_form' => ['name' => 'Proctowell order form', 'type' => 'order_form', 'file' => 'order-form.html'],
            'comments' => ['name' => 'Proctowell comments', 'type' => 'comments', 'file' => 'comments.html'],
            'custom' => ['name' => 'Proctowell roulette', 'type' => 'custom', 'file' => 'roulette.html'],
        ];

        $components = [];

        foreach ($definitions as $key => $definition) {
            $components[$key] = Component::query()->updateOrCreate(
                ['name' => $definition['name'], 'vertical_id' => $vertical->id],
                [
                    'type' => $definition['type'],
                    'html_code' => $this->content($definition['file']),
                    'is_active' => true,
                ],
            );
        }

        return $components;
    }

    private function content(string $file): string
    {
        $path = database_path(self::CONTENT_DIRECTORY.'/'.$file);

        if (! is_file($path)) {
            throw new RuntimeException("Missing landing content file: {$path}");
        }

        return (string) file_get_contents($path);
    }
}
