<?php

use App\Models\AffiliateNetwork;
use App\Models\Landing;
use App\Models\Offer;
use App\Models\Story;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Build a landing with tracker macros and a partner webhook configuration.
 *
 * @param  array<string, mixed>  $landingAttributes
 * @param  array<string, mixed>  $offerAttributes
 * @param  array<string, mixed>  $networkAttributes
 * @return array{offer: Offer, story: Story, landing: Landing, network: AffiliateNetwork}
 */
function trackerLanding(array $landingAttributes = [], array $offerAttributes = [], array $networkAttributes = []): array
{
    $network = AffiliateNetwork::factory()->create(array_merge([
        'driver' => 'webhook',
        'config' => [],
    ], $networkAttributes));

    $offer = Offer::factory()->create(array_merge([
        'affiliate_network_id' => $network->id,
        'product_name' => 'Chondrodox',
        'network_config' => [
            'webhook_url' => 'https://partner.test/leads',
            'external_offer_id' => 'EXT-1',
        ],
        'head_scripts' => '<script>window.head = "{{subid}}";</script>',
        'body_scripts' => '<script>window.body = "{{city}}";</script>',
        'thanks_scripts' => '<script>window.thanks = true;</script>',
    ], $offerAttributes));

    $story = Story::factory()->create([
        'vertical_id' => $offer->vertical_id,
        'title' => 'Keitaro landing',
        'meta_description' => 'Tracker landing',
        'content' => '<main>{{subid}}|{{pixel}}|{{city}}|{{landing_id}}|{{offer_id}}</main>[[CHUNK]]<form data-lead-form><input type="hidden" name="subid" value="{{subid}}"><input type="hidden" name="landing_id" value="{{landing_id}}"></form>',
    ]);

    $landing = Landing::factory()->create(array_merge([
        'offer_id' => $offer->id,
        'story_id' => $story->id,
        'components_map' => [],
        'loading_mode' => 'chunks_timer',
        'loading_config' => ['delay_ms' => 3000],
    ], $landingAttributes));

    return compact('offer', 'story', 'landing', 'network');
}
