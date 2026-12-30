<?php

namespace App\Services;

use App\Models\Component;
use App\Models\Landing;
use App\Models\Offer;
use App\Models\Story;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Forgets the compiled payload of every landing affected by a content change.
 *
 * The cache key layout lives here so models, the builder, and the render
 * controller cannot drift apart.
 */
class LandingCacheInvalidator
{
    public const CACHE_PREFIX = 'landing_compiled_';

    public const DOMAIN_CACHE_PREFIX = 'landing_domain_';

    public static function cacheKey(string $slug): string
    {
        return self::CACHE_PREFIX.$slug;
    }

    public static function domainKey(string $host): string
    {
        return self::DOMAIN_CACHE_PREFIX.strtolower($host);
    }

    public static function forgetSlug(string $slug): void
    {
        Cache::forget(self::cacheKey($slug));
    }

    /**
     * Resolve the landing parked on a host without hitting the database on
     * every request.
     *
     * A host without a landing is cached as an empty string: `rememberForever`
     * stores a `null` but cannot tell it apart from a cache miss afterwards,
     * so `null` would send every request from an unknown host back to the
     * database.
     */
    public static function slugForDomain(string $host): ?string
    {
        $slug = Cache::rememberForever(self::domainKey($host), static function () use ($host): string {
            $value = Landing::query()
                ->whereRaw('LOWER(domain) = ?', [strtolower($host)])
                ->value('slug');

            return is_string($value) ? $value : '';
        });

        return $slug === '' ? null : $slug;
    }

    public static function forgetDomain(?string $domain): void
    {
        if (is_string($domain) && $domain !== '') {
            Cache::forget(self::domainKey($domain));
        }
    }

    public static function forOffer(Offer $offer): void
    {
        foreach ($offer->landings()->pluck('slug') as $slug) {
            if (is_string($slug)) {
                self::forgetSlug($slug);
            }
        }
    }

    public static function forStory(Story $story): void
    {
        $slugs = Landing::query()
            ->where(function (Builder $query) use ($story): void {
                $query->where('story_id', $story->id)
                    ->orWhere('whitepage_story_id', $story->id);
            })
            ->pluck('slug');

        foreach ($slugs as $slug) {
            if (is_string($slug)) {
                self::forgetSlug($slug);
            }
        }
    }

    /**
     * Invalidate the landings that actually embed the component.
     *
     * `components_map` is scanned in PHP because SQLite cannot query JSON
     * columns portably here, and a vertical-wide flush would also drop the
     * payloads of landings that never use the edited component.
     */
    public static function forComponent(Component $component): void
    {
        $landings = Landing::query()
            ->whereNotNull('components_map')
            ->get(['slug', 'components_map']);

        foreach ($landings as $landing) {
            $componentIds = array_map(
                static fn (int|string|null $id): int => (int) $id,
                $landing->components_map ?? [],
            );

            if (in_array($component->id, $componentIds, true)) {
                self::forgetSlug($landing->slug);
            }
        }
    }
}
