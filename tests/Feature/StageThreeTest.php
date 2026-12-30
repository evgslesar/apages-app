<?php

use App\Jobs\SendLeadToNetworkJob;
use App\Models\Lead;
use App\Services\Affiliate\WebhookDriver;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

test('the webhook driver sends the lead and stores the external id', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://partner.test/leads' => Http::response(['id' => 'EXT-42'], 200),
    ]);

    $scenario = trackerLanding();
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
        'subid' => 'click-42',
    ]);

    (new SendLeadToNetworkJob($lead))->handle(new WebhookDriver);

    $lead->refresh();

    expect($lead->status)->toBe('sent')
        ->and($lead->attempts)->toBe(1)
        ->and($lead->external_id)->toBe('EXT-42')
        ->and($lead->network_response)->toBe(['id' => 'EXT-42']);

    Http::assertSent(function (ClientRequest $request) use ($lead): bool {
        return $request->url() === 'https://partner.test/leads'
            && $request['name'] === $lead->name
            && $request['phone'] === $lead->phone
            && $request['subid'] === 'click-42'
            && $request['offer_id'] === 'EXT-1';
    });
});

test('the webhook driver falls back to order_id and raw response bodies', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://partner.test/leads' => Http::response('accepted', 200),
    ]);

    $scenario = trackerLanding();
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $result = (new WebhookDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeTrue()
        ->and($result['external_id'])->toBeNull()
        ->and($result['response'])->toBe(['raw' => 'accepted']);
});

test('the webhook driver falls back to the network base url and order id', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://network.test/lead' => Http::response(['order_id' => 'ORDER-9'], 200),
    ]);

    $scenario = trackerLanding([], ['network_config' => []], [
        'config' => ['base_url' => 'https://network.test/lead'],
    ]);

    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $result = (new WebhookDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeTrue()
        ->and($result['external_id'])->toBe('ORDER-9');

    Http::assertSent(function (ClientRequest $request): bool {
        return $request->url() === 'https://network.test/lead';
    });
});

test('the webhook driver rejects a non-http url', function () {
    Http::preventStrayRequests();

    $scenario = trackerLanding([], [
        'network_config' => ['webhook_url' => 'javascript:alert(1)'],
    ]);

    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $result = (new WebhookDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeFalse()
        ->and($result['response'])->toBe(['error' => 'No valid webhook URL configured']);

    Http::assertNothingSent();
});

test('a rejected webhook marks the lead failed and retries the job', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://partner.test/leads' => Http::response(['error' => 'Rejected'], 422),
    ]);

    $scenario = trackerLanding();
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $job = new SendLeadToNetworkJob($lead);

    expect(fn () => $job->handle(new WebhookDriver))
        ->toThrow(RuntimeException::class, 'Affiliate network rejected lead #'.$lead->id);

    $lead->refresh();

    expect($lead->status)->toBe('failed')
        ->and($lead->attempts)->toBe(1)
        ->and($lead->external_id)->toBeNull()
        ->and($lead->network_response)->toBe(['error' => 'Rejected'])
        ->and($job->tries)->toBe(4)
        ->and($job->backoff())->toBe([60, 300, 900]);
});

test('the webhook driver reports a missing partner url', function () {
    Http::preventStrayRequests();

    $scenario = trackerLanding([], ['network_config' => []]);
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $result = (new WebhookDriver)->send($lead->load('offer.affiliateNetwork'));

    expect($result['success'])->toBeFalse()
        ->and($result['external_id'])->toBeNull()
        ->and($result['response'])->toBe(['error' => 'No valid webhook URL configured']);

    Http::assertNothingSent();
});
