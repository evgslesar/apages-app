<?php

use App\Models\Component;
use App\Models\Landing;
use App\Models\Offer;
use App\Models\Story;
use App\Models\User;
use App\Services\LandingBuilderService;
use App\Services\TailwindCompiler;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Build a complete landing scenario with components and an optional whitepage.
 *
 * @param  array<string, mixed>  $landingAttributes
 * @param  array<string, mixed>  $storyAttributes
 * @return array{offer: Offer, story: Story, whitepage: Story|null, landing: Landing, header: Component, orderForm: Component}
 */
function stageTwoLanding(array $landingAttributes = [], array $storyAttributes = [], ?string $whitepageContent = null): array
{
    $offer = Offer::factory()->create([
        'product_name' => 'Chondrodox',
        'price_old' => '59.90',
        'price_new' => '29.90',
        'head_scripts' => '<script>window.headScript = true;</script>',
        'body_scripts' => '<script>window.bodyScript = true;</script>',
    ]);

    $header = Component::factory()->create([
        'vertical_id' => $offer->vertical_id,
        'type' => 'header',
        'html_code' => '<header class="p-4">Header</header>',
    ]);

    $orderForm = Component::factory()->create([
        'vertical_id' => $offer->vertical_id,
        'type' => 'order_form',
        'html_code' => '<form class="p-6">Order</form>',
    ]);

    $story = Story::factory()->create(array_merge([
        'vertical_id' => $offer->vertical_id,
        'title' => 'Compiled landing',
        'meta_description' => 'Compiled description',
        'content' => '[[HEADER]]<main class="max-w-3xl p-6"><h1>{{product_name}}</h1><p>{{current_date}}</p></main>[[CHUNK]]<p class="mt-4">{{price_new}} {{currency}}</p>[[ORDER_FORM]]',
    ], $storyAttributes));

    $whitepage = null;

    if ($whitepageContent !== null) {
        $whitepage = Story::factory()->create([
            'vertical_id' => $offer->vertical_id,
            'name' => 'Whitepage',
            'title' => 'Whitepage title',
            'content' => $whitepageContent,
        ]);
    }

    if ($whitepage !== null && ! array_key_exists('whitepage_story_id', $landingAttributes)) {
        $landingAttributes['whitepage_story_id'] = $whitepage->id;
    }

    $landing = Landing::factory()->create(array_merge([
        'offer_id' => $offer->id,
        'story_id' => $story->id,
        'components_map' => ['HEADER' => $header->id, 'ORDER_FORM' => $orderForm->id],
        'loading_mode' => 'chunks_timer',
        'loading_config' => ['delay_ms' => 3000],
    ], $landingAttributes));

    return compact('offer', 'story', 'whitepage', 'landing', 'header', 'orderForm');
}

test('the builder compiles markers, variables, and timer chunks into the cache', function () {
    $this->travelTo('2026-12-01 10:00:00');
    $scenario = stageTwoLanding();

    $compiledInput = '';

    $this->mock(TailwindCompiler::class)
        ->shouldReceive('compile')
        ->once()
        ->withArgs(function (string $html) use (&$compiledInput): bool {
            $compiledInput = $html;

            return true;
        })
        ->andReturn('/* compiled-css */');

    $payload = app(LandingBuilderService::class)->build($scenario['landing']);

    expect($payload['chunks'])->toHaveCount(2)
        ->and($payload['chunks'][0])->toContain('<header class="p-4">Header</header>')
        ->toContain('<h1>Chondrodox</h1>')
        ->toContain('01.12.2026')
        ->not->toContain('[[')
        ->not->toContain('{{')
        ->and($payload['chunks'][1])->toContain('<form class="p-6">Order</form>')
        ->toContain('29.90 EUR')
        ->not->toContain('[[')
        ->and($payload['css'])->toBe('/* compiled-css */')
        ->and($payload['title'])->toBe('Compiled landing')
        ->and($payload['meta_description'])->toBe('Compiled description')
        ->and($payload['head_scripts'])->toContain('window.headScript')
        ->and($payload['loading_mode'])->toBe('chunks_timer')
        ->and($payload['loading_config'])->toBe(['delay_ms' => 3000])
        ->and($compiledInput)->toContain('Header')->toContain('Order');

    expect(Cache::get(app(LandingBuilderService::class)->cacheKey($scenario['landing']->slug)))
        ->toBe($payload)
        ->and($scenario['landing']->fresh()->compiled_at)->not->toBeNull();
});

test('instant mode serves a single chunk without chunk markers', function () {
    $scenario = stageTwoLanding([
        'loading_mode' => 'instant',
        'loading_config' => null,
    ]);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $payload = app(LandingBuilderService::class)->build($scenario['landing']);

    expect($payload['chunks'])->toHaveCount(1)
        ->and($payload['chunks'][0])->toContain('Header')
        ->toContain('29.90')
        ->not->toContain('[[CHUNK]]')
        ->and($payload['loading_config'])->toBe(['delay_ms' => 3000]);
});

test('whitepage swap serves the whitepage as the first chunk', function () {
    $whitepageContent = '<section class="p-2">General wellness</section>';

    $scenario = stageTwoLanding(
        ['loading_mode' => 'whitepage_swap', 'loading_config' => null],
        [],
        $whitepageContent,
    );

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $payload = app(LandingBuilderService::class)->build($scenario['landing']);

    expect($payload['loading_mode'])->toBe('whitepage_swap')
        ->and($payload['chunks'])->toHaveCount(3)
        ->and($payload['chunks'][0])->toBe($whitepageContent)
        ->and($payload['chunks'][1])->toContain('Header')
        ->and($payload['chunks'][2])->toContain('29.90 EUR')
        ->and($payload['loading_config'])->toBe(['delay_ms' => 3000]);
});

test('the preview route renders the compiled payload and reuses the cache', function () {
    $this->actingAs(User::factory()->create());
    $scenario = stageTwoLanding();

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('/* preview-css */');

    $url = route('landing.preview', $scenario['landing']->slug);

    $response = $this->get($url)
        ->assertOk()
        ->assertSee('/* preview-css */', false)
        ->assertSee('<header class="p-4">Header</header>', false)
        ->assertSee('setInterval', false)
        ->assertDontSee('[[HEADER]]', false);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $this->get($url)
        ->assertOk()
        ->assertSee('/* preview-css */', false);
});

test('the preview route rebuilds the cache when fresh is requested', function () {
    $this->actingAs(User::factory()->create());
    $scenario = stageTwoLanding();

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->twice()->andReturn('/* fresh-css */');

    $url = route('landing.preview', $scenario['landing']->slug);

    $this->get($url)->assertOk();
    $this->get($url.'?fresh=1')->assertOk()->assertSee('/* fresh-css */', false);
});

test('chunk responses are served from the compiled cache', function () {
    $scenario = stageTwoLanding();

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    app(LandingBuilderService::class)->build($scenario['landing']);

    $this->get(route('landing.chunk', ['slug' => $scenario['landing']->slug, 'index' => 1]))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertSee('29.90 EUR');

    $this->get(route('landing.chunk', ['slug' => $scenario['landing']->slug, 'index' => 99]))
        ->assertNotFound();

    $this->get(route('landing.chunk', ['slug' => 'missing-slug', 'index' => 0]))
        ->assertNotFound();
});

test('the preview route returns not found for an unknown slug', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('landing.preview', 'missing-slug'))->assertNotFound();
});

test('a tailwind failure is not cached', function () {
    $scenario = stageTwoLanding();

    $this->mock(TailwindCompiler::class)
        ->shouldReceive('compile')
        ->once()
        ->andThrow(new RuntimeException('Tailwind compilation failed'));

    $builder = app(LandingBuilderService::class);

    expect(fn () => $builder->build($scenario['landing']))
        ->toThrow(RuntimeException::class, 'Tailwind compilation failed');

    expect(Cache::has($builder->cacheKey($scenario['landing']->slug)))->toBeFalse()
        ->and($scenario['landing']->fresh()->compiled_at)->toBeNull();
});
