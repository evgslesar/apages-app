<?php

use App\Models\Component;
use App\Models\Landing;
use App\Models\Story;
use App\Services\LandingBuilderService;
use App\Services\TailwindCompiler;
use Illuminate\Support\Facades\Cache;

test('saving or deleting a landing forgets its compiled payload', function () {
    $scenario = trackerLanding();
    $key = app(LandingBuilderService::class)->cacheKey($scenario['landing']->slug);

    Cache::forever($key, ['chunks' => ['compiled']]);
    $scenario['landing']->touch();

    expect(Cache::has($key))->toBeFalse();

    Cache::forever($key, ['chunks' => ['compiled']]);
    $scenario['landing']->delete();

    expect(Cache::has($key))->toBeFalse();
});

test('renaming a landing forgets the payload stored under the old slug', function () {
    $scenario = trackerLanding();
    $builder = app(LandingBuilderService::class);
    $oldKey = $builder->cacheKey($scenario['landing']->slug);

    Cache::forever($oldKey, ['chunks' => ['compiled']]);

    $scenario['landing']->update(['slug' => 'renamed-landing']);

    expect(Cache::has($oldKey))->toBeFalse()
        ->and(Cache::has($builder->cacheKey('renamed-landing')))->toBeFalse();
});

test('the builder keeps its own payload cached after recording compiled_at', function () {
    $scenario = trackerLanding();

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $builder = app(LandingBuilderService::class);
    $payload = $builder->build($scenario['landing']);

    expect(Cache::get($builder->cacheKey($scenario['landing']->slug)))->toBe($payload)
        ->and($scenario['landing']->fresh()->compiled_at)->not->toBeNull();
});

test('saving an offer forgets every linked landing payload', function () {
    $scenario = trackerLanding();

    $secondStory = Story::factory()->create(['vertical_id' => $scenario['offer']->vertical_id]);
    $secondLanding = Landing::factory()->create([
        'offer_id' => $scenario['offer']->id,
        'story_id' => $secondStory->id,
        'loading_mode' => 'instant',
    ]);

    $builder = app(LandingBuilderService::class);
    $firstKey = $builder->cacheKey($scenario['landing']->slug);
    $secondKey = $builder->cacheKey($secondLanding->slug);

    Cache::forever($firstKey, ['chunks' => ['one']]);
    Cache::forever($secondKey, ['chunks' => ['two']]);

    $scenario['offer']->touch();

    expect(Cache::has($firstKey))->toBeFalse()
        ->and(Cache::has($secondKey))->toBeFalse();
});

test('saving a story forgets the payloads that use it as the main or whitepage story', function () {
    $scenario = trackerLanding();
    $builder = app(LandingBuilderService::class);

    $whitepageStory = Story::factory()->create(['vertical_id' => $scenario['offer']->vertical_id]);

    $whitepageLanding = Landing::factory()->create([
        'offer_id' => $scenario['offer']->id,
        'story_id' => $scenario['story']->id,
        'whitepage_story_id' => $whitepageStory->id,
        'loading_mode' => 'whitepage_swap',
    ]);

    $mainKey = $builder->cacheKey($scenario['landing']->slug);
    $whitepageKey = $builder->cacheKey($whitepageLanding->slug);

    Cache::forever($mainKey, ['chunks' => ['compiled']]);
    Cache::forever($whitepageKey, ['chunks' => ['compiled']]);

    $whitepageStory->touch();

    expect(Cache::has($whitepageKey))->toBeFalse()
        ->and(Cache::has($mainKey))->toBeTrue();

    $scenario['story']->touch();

    expect(Cache::has($mainKey))->toBeFalse();
});

test('saving a component forgets payloads that embed it', function () {
    $scenario = trackerLanding();

    $component = Component::factory()->create([
        'vertical_id' => $scenario['offer']->vertical_id,
        'type' => 'header',
    ]);

    $scenario['landing']->update([
        'components_map' => ['HEADER' => $component->id],
        'loading_mode' => 'instant',
    ]);

    $key = app(LandingBuilderService::class)->cacheKey($scenario['landing']->slug);
    Cache::forever($key, ['chunks' => ['compiled']]);

    $component->touch();

    expect(Cache::has($key))->toBeFalse();
});

test('saving a component keeps payloads of landings that do not embed it', function () {
    $scenario = trackerLanding();

    $component = Component::factory()->create([
        'vertical_id' => $scenario['offer']->vertical_id,
        'type' => 'header',
    ]);

    $scenario['landing']->update([
        'components_map' => ['HEADER' => $component->id],
        'loading_mode' => 'instant',
    ]);

    $otherStory = Story::factory()->create(['vertical_id' => $scenario['offer']->vertical_id]);
    $otherLanding = Landing::factory()->create([
        'offer_id' => $scenario['offer']->id,
        'story_id' => $otherStory->id,
        'loading_mode' => 'instant',
    ]);

    $builder = app(LandingBuilderService::class);
    $embeddedKey = $builder->cacheKey($scenario['landing']->slug);
    $otherKey = $builder->cacheKey($otherLanding->slug);

    Cache::forever($embeddedKey, ['chunks' => ['compiled']]);
    Cache::forever($otherKey, ['chunks' => ['compiled']]);

    $component->touch();

    expect(Cache::has($embeddedKey))->toBeFalse()
        ->and(Cache::has($otherKey))->toBeTrue();
});
