<?php

use App\Jobs\SendLeadToNetworkJob;
use App\Models\Lead;
use App\Services\Affiliate\ShakesProDriver;
use App\Services\Affiliate\WebhookDriver;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

/**
 * @param  array<string, mixed>  $networkAttributes
 * @param  array<string, mixed>  $offerAttributes
 */
function shakesLanding(array $networkAttributes = [], array $offerAttributes = []): array
{
    return trackerLanding([], array_merge([
        'network_config' => [
            'offer_id' => '1234',
            'stream_code' => 'abcd',
            'landing_url' => 'https://original-shakes-landing.test',
        ],
    ], $offerAttributes), array_merge([
        'name' => 'Shakes.pro',
        'driver' => 'shakes',
        'config' => [
            'api_key' => 'shakes-key',
            'base_url' => 'https://shakes.test/?r=/api/order/in',
        ],
    ], $networkAttributes));
}

test('the shakes driver posts the lead and stores the external id', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://shakes.test/*' => Http::response(['status' => 'ok', 'id' => '9981'], 200),
    ]);

    $scenario = shakesLanding();
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
        'subid' => 'click-77',
        'extra_data' => ['referrer' => 'https://tracker.test', 'sub2' => 'b2', 'sub3' => 'b3'],
    ]);

    $result = (new ShakesProDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeTrue()
        ->and($result['external_id'])->toBe('9981')
        ->and($result['response'])->toBe(['status' => 'ok', 'id' => '9981']);

    Http::assertSent(function (ClientRequest $request) use ($lead): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return str_starts_with($request->url(), 'https://shakes.test/?r=/api/order/in')
            && $query['key'] === 'shakes-key'
            && $query['l'] === '1'
            && $request->isForm()
            && $request['countryCode'] === 'SI'
            && $request['name'] === $lead->name
            && $request['phone'] === $lead->phone
            && $request['offerId'] === '1234'
            && $request['streamCode'] === 'abcd'
            && $request['landingUrl'] === 'https://original-shakes-landing.test'
            && $request['sub1'] === 'click-77'
            && $request['sub2'] === 'b2'
            && $request['sub3'] === 'b3'
            && $request['sub4'] === ''
            && $request['referrer'] === 'https://tracker.test'
            && $request['ip'] === $lead->ip;
    });
});

test('the shakes driver falls back to order_id and the default endpoint', function () {
    Http::preventStrayRequests();
    Http::fake([
        'http://shakes.pro/*' => Http::response(['status' => 'success', 'order_id' => 4242], 200),
    ]);

    $scenario = shakesLanding(['config' => ['api_key' => 'shakes-key']]);
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $result = (new ShakesProDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeTrue()
        ->and($result['external_id'])->toBe('4242');
});

test('the shakes driver treats a non ok status as a failure', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://shakes.test/*' => Http::response(['status' => 'error', 'message' => 'Bad stream'], 200),
    ]);

    $scenario = shakesLanding();
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $result = (new ShakesProDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeFalse()
        ->and($result['external_id'])->toBeNull()
        ->and($result['response'])->toBe(['status' => 'error', 'message' => 'Bad stream']);
});

test('the shakes driver refuses to send without the stream code', function () {
    Http::preventStrayRequests();

    $scenario = shakesLanding([], ['network_config' => ['offer_id' => '1234']]);
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $result = (new ShakesProDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeFalse()
        ->and($result['external_id'])->toBeNull()
        ->and($result['response'])->toBe(['error' => 'Shakes.pro requires api_key, offer_id, and stream_code']);

    Http::assertNothingSent();
});

test('the shakes driver rejects a non-http endpoint', function () {
    Http::preventStrayRequests();

    $scenario = shakesLanding(['config' => ['api_key' => 'shakes-key', 'base_url' => 'javascript:alert(1)']]);
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $result = (new ShakesProDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeFalse()
        ->and($result['response'])->toBe(['error' => 'No valid Shakes.pro endpoint configured']);

    Http::assertNothingSent();
});

test('the job routes a shakes network to the shakes driver', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://shakes.test/*' => Http::response(['status' => 'ok', 'id' => '9981'], 200),
    ]);

    $scenario = shakesLanding();
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
        'subid' => 'click-job',
    ]);

    (new SendLeadToNetworkJob($lead))->handle(new WebhookDriver);

    $lead->refresh();

    expect($lead->status)->toBe('sent')
        ->and($lead->attempts)->toBe(1)
        ->and($lead->external_id)->toBe('9981')
        ->and($lead->network_response)->toBe(['status' => 'ok', 'id' => '9981']);

    Http::assertSentCount(1);
});
