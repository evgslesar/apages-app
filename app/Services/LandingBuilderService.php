<?php

namespace App\Services;

use App\Models\Component;
use App\Models\Landing;
use App\Models\Offer;
use App\Models\Story;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class LandingBuilderService
{
    public function __construct(
        private readonly TailwindCompiler $tailwind,
        private readonly CssObfuscatorService $obfuscator,
        private readonly HtmlMinifierService $minifier,
    ) {}

    /**
     * Compile the landing into a cacheable payload of ready-to-serve chunks.
     *
     * @return array{
     *     landing_id: int,
     *     offer_id: int,
     *     title: string,
     *     meta_description: string|null,
     *     language: string,
     *     css: string,
     *     head_scripts: string,
     *     body_scripts: string,
     *     loading_mode: string,
     *     loading_config: array<string, mixed>,
     *     chunks: list<string>
     * }
     */
    public function build(Landing $landing): array
    {
        $landing->loadMissing(['offer', 'story', 'whitepageStory']);

        $offer = $landing->offer;
        $story = $landing->story;

        if (! $offer instanceof Offer || ! $story instanceof Story) {
            throw new RuntimeException('Landing is missing its offer or story.');
        }

        $mainHtml = $this->compileHtml($story->content, $landing);

        $chunks = match ($landing->loading_mode) {
            'whitepage_swap' => [
                $this->compileHtml($landing->whitepageStory->content, $landing),
                ...$this->splitIntoChunks($mainHtml),
            ],
            'chunks_timer', 'chunks_interaction' => $this->splitIntoChunks($mainHtml),
            default => [str_replace('[[CHUNK]]', '', $mainHtml)],
        };

        $css = $this->tailwind->compile(implode("\n", $chunks));

        if ($landing->obfuscation_enabled) {
            $seed = $landing->obfuscation_seed;

            if (! is_string($seed) || $seed === '') {
                $seed = Str::random(32);
                $landing->updateQuietly(['obfuscation_seed' => $seed]);
            }

            $obfuscated = $this->obfuscator->obfuscate($chunks, $css, $seed);
            $chunks = $obfuscated['chunks'];
            $css = $obfuscated['css'];
        }

        $chunks = array_values(array_map(
            fn (string $chunk): string => $this->minifier->minify($chunk),
            $chunks,
        ));

        $payload = [
            'landing_id' => $landing->id,
            'offer_id' => $offer->id,
            'title' => $story->title,
            'meta_description' => $story->meta_description,
            'language' => (string) $offer->language,
            'css' => $css,
            'head_scripts' => $offer->head_scripts ?? '',
            'body_scripts' => $offer->body_scripts ?? '',
            'loading_mode' => $landing->loading_mode,
            'loading_config' => $landing->loading_config ?? ['delay_ms' => 3000],
            'chunks' => $chunks,
        ];

        Cache::forever($this->cacheKey($landing->slug), $payload);

        $landing->updateQuietly(['compiled_at' => now()]);

        return $payload;
    }

    public function cacheKey(string $slug): string
    {
        return LandingCacheInvalidator::cacheKey($slug);
    }

    private function compileHtml(string $content, Landing $landing): string
    {
        $map = $landing->components_map ?? [];

        if ($map !== []) {
            $ids = array_values(array_filter(array_map(
                static fn (int|string|null $id): int => (int) $id,
                $map,
            )));

            if ($ids !== []) {
                $components = Component::query()->whereIn('id', $ids)->get()->keyBy('id');

                foreach ($map as $marker => $componentId) {
                    $component = $components->get((int) $componentId);
                    $html = $component instanceof Component ? $component->html_code : '';
                    $content = str_replace('[['.strtoupper((string) $marker).']]', $html, $content);
                }
            }
        }

        $offer = $landing->offer;

        if (! $offer instanceof Offer) {
            throw new RuntimeException('Landing is missing its offer.');
        }

        $variables = [
            '{{product_name}}' => (string) $offer->product_name,
            '{{price_new}}' => (string) $offer->price_new,
            '{{price_old}}' => (string) ($offer->price_old ?? ''),
            '{{currency}}' => (string) $offer->currency,
            '{{geo}}' => (string) $offer->geo,
            '{{current_date}}' => now()->format('d.m.Y'),
        ];

        return str_replace(array_keys($variables), array_values($variables), $content);
    }

    /**
     * @return list<string>
     */
    private function splitIntoChunks(string $html): array
    {
        $parts = array_map('trim', explode('[[CHUNK]]', $html));

        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
