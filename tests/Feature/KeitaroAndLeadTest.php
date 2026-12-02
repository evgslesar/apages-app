<?php

use App\Jobs\SendLeadToNetworkJob;
use App\Models\Lead;
use App\Models\User;
use App\Services\LandingBuilderService;
use App\Services\TailwindCompiler;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;

test('the render endpoint rejects requests without the shared token', function () {
    config()->set('services.keitaro.render_token', 'secret-token');

    $scenario = trackerLanding();
    $url = route('landing.render', $scenario['landing']->slug);

    $this->get($url)->assertForbidden();
    $this->withHeader('X-Render-Token', 'wrong-token')->get($url)->assertForbidden();
});

test('the render endpoint is closed when no token is configured', function () {
    config()->set('services.keitaro.render_token', null);

    $scenario = trackerLanding();

    $this->withHeader('X-Render-Token', 'anything')
        ->get(route('landing.render', $scenario['landing']->slug))
        ->assertForbidden();
});

test('the render endpoint substitutes tracker macros in chunks and scripts', function () {
    config()->set('services.keitaro.render_token', 'secret-token');

    $scenario = trackerLanding();
    $landing = $scenario['landing'];
    $offer = $scenario['offer'];

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('/* css */');

    $url = route('landing.render', $landing->slug).'?'.http_build_query([
        'subid' => 'sub-123',
        'pixel' => 'px-9',
        'city' => 'Ljubljana',
    ]);

    $this->withHeader('X-Render-Token', 'secret-token')
        ->get($url)
        ->assertOk()
        ->assertSee('sub-123|px-9|Ljubljana|'.$landing->id.'|'.$offer->id, false)
        ->assertSee('window.head = "sub-123";', false)
        ->assertSee('window.body = "Ljubljana";', false)
        ->assertDontSee('{{subid}}', false);
});

test('the render endpoint resolves the media base for a foreign origin', function () {
    config()->set('services.keitaro.render_token', 'secret-token');

    $scenario = trackerLanding();
    $scenario['story']->update([
        'content' => '<main><img src="{{media_base}}/media/proctowell/product.webp" alt=""></main>[[CHUNK]]<p><img src="{{media_base}}/media/proctowell/or1.webp" alt=""></p>',
    ]);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $base = rtrim((string) config('app.url'), '/');

    $this->withHeader('X-Render-Token', 'secret-token')
        ->get(route('landing.render', $scenario['landing']->slug))
        ->assertOk()
        ->assertSee('src="'.$base.'/media/proctowell/product.webp"', false)
        ->assertDontSee('{{media_base}}', false);

    $this->get(route('landing.chunk', ['slug' => $scenario['landing']->slug, 'index' => 1]))
        ->assertOk()
        ->assertSee('src="'.$base.'/media/proctowell/or1.webp"', false)
        ->assertDontSee('{{media_base}}', false);
});

test('the render endpoint substitutes fresh visits into the same cached payload', function () {
    config()->set('services.keitaro.render_token', 'secret-token');

    $scenario = trackerLanding();
    $url = route('landing.render', $scenario['landing']->slug);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->withHeader('X-Render-Token', 'secret-token')
        ->get($url.'?subid=first-visit')
        ->assertOk()
        ->assertSee('first-visit', false);

    $this->withHeader('X-Render-Token', 'secret-token')
        ->get($url.'?subid=second-visit')
        ->assertOk()
        ->assertSee('second-visit', false)
        ->assertDontSee('first-visit', false);
});

test('the render endpoint rebuilds the payload when fresh is requested', function () {
    config()->set('services.keitaro.render_token', 'secret-token');

    $scenario = trackerLanding();
    $url = route('landing.render', $scenario['landing']->slug);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->twice()->andReturn('');

    $this->withHeader('X-Render-Token', 'secret-token')
        ->get($url)
        ->assertOk();

    $this->withHeader('X-Render-Token', 'secret-token')
        ->get($url.'?fresh=1')
        ->assertOk();
});

test('runtime macro values cannot inject markup or scripts', function () {
    config()->set('services.keitaro.render_token', 'secret-token');

    $scenario = trackerLanding();
    $payload = '<script>alert(1)</script><img src=x onerror=alert(2)>';

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $url = route('landing.render', $scenario['landing']->slug).'?'.http_build_query([
        'subid' => $payload,
        'city' => '"><script>alert(3)</script>',
    ]);

    $this->withHeader('X-Render-Token', 'secret-token')
        ->get($url)
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<img src=x', false)
        ->assertDontSee('"><script>', false)
        ->assertSee('scriptalert1/scriptimg srcx onerroralert2', false);
});

test('chunk responses receive the runtime macros of the current visit', function () {
    $scenario = trackerLanding();

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');
    app(LandingBuilderService::class)->build($scenario['landing']);

    $url = route('landing.chunk', [
        'slug' => $scenario['landing']->slug,
        'index' => 1,
    ]).'?'.http_build_query(['subid' => 'chunk-sub']);

    $this->get($url, ['Origin' => 'https://tracker.example'])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertSee('name="subid" value="chunk-sub"', false)
        ->assertSee('name="landing_id" value="'.$scenario['landing']->id.'"', false);
});

test('the preview endpoint applies runtime macros for local testing', function () {
    $this->actingAs(User::factory()->create());
    $scenario = trackerLanding();

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->get(route('landing.preview', $scenario['landing']->slug).'?subid=preview-sub')
        ->assertOk()
        ->assertSee('preview-sub', false);
});

test('the lead api allows cross-origin tracker requests', function () {
    $this->withHeaders([
        'Origin' => 'https://tracker.example',
        'Access-Control-Request-Method' => 'POST',
        'Access-Control-Request-Headers' => 'content-type',
    ])->options('/api/leads')
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertHeader('Access-Control-Allow-Headers', 'content-type');
});

test('the render shell declares the language of the offer', function () {
    config()->set('services.keitaro.render_token', 'secret-token');

    $scenario = trackerLanding([], ['language' => 'de']);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->withHeader('X-Render-Token', 'secret-token')
        ->get(route('landing.render', $scenario['landing']->slug))
        ->assertOk()
        ->assertSee('<html lang="de">', false);
});

test('a lead is stored, queued, and redirected to its signed thanks page', function () {
    Queue::fake();

    $scenario = trackerLanding();
    $landing = $scenario['landing'];

    $response = $this->withHeader('User-Agent', 'KeitaroLeadTest')
        ->postJson('/api/leads', [
            'landing_id' => $landing->id,
            'name' => 'Ana',
            'phone' => '+386 40 123 456',
            'subid' => 'click-1',
            'pixel' => 'px-1',
            'city' => 'Ljubljana',
        ])
        ->assertOk()
        ->assertJson(['ok' => true]);

    $lead = Lead::query()->firstOrFail();

    expect($lead->landing_id)->toBe($landing->id)
        ->and($lead->offer_id)->toBe($scenario['offer']->id)
        ->and($lead->name)->toBe('Ana')
        ->and($lead->phone)->toBe('+386 40 123 456')
        ->and($lead->subid)->toBe('click-1')
        ->and($lead->status)->toBe('pending')
        ->and($lead->attempts)->toBe(0)
        ->and($lead->user_agent)->toBe('KeitaroLeadTest')
        ->and($lead->extra_data)->toMatchArray(['pixel' => 'px-1', 'city' => 'Ljubljana']);

    Queue::assertPushed(SendLeadToNetworkJob::class, function (SendLeadToNetworkJob $job) use ($lead): bool {
        return $job->lead->is($lead);
    });

    $redirect = $response->json('redirect');

    expect($redirect)->toBeString()->toContain('/thanks/'.$lead->id);

    $this->get($redirect)
        ->assertOk()
        ->assertSee('Ana')
        ->assertSee('window.thanks = true;', false);
});

test('the lead api accepts the form encoded submission of the landing form', function () {
    Queue::fake();

    $scenario = trackerLanding();

    $this->post('/api/leads', [
        'landing_id' => $scenario['landing']->id,
        'name' => 'Marko',
        'phone' => '+386 31 555 000',
        'subid' => 'form-sub',
    ])->assertOk()->assertJson(['ok' => true]);

    $lead = Lead::query()->firstOrFail();

    expect($lead->name)->toBe('Marko')
        ->and($lead->phone)->toBe('+386 31 555 000')
        ->and($lead->subid)->toBe('form-sub');

    Queue::assertPushed(SendLeadToNetworkJob::class);
});

test('the honeypot accepts the request without creating a lead', function () {
    Queue::fake();

    $scenario = trackerLanding();

    $this->postJson('/api/leads', [
        'landing_id' => $scenario['landing']->id,
        'phone' => '+38640123456',
        'website' => 'https://spam.example',
    ])
        ->assertOk()
        ->assertJson(['ok' => true, 'redirect' => '/']);

    expect(Lead::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('lead intake validates the landing, phone, and optional name', function () {
    $scenario = trackerLanding();

    $this->postJson('/api/leads', [])->assertUnprocessable();

    $this->postJson('/api/leads', [
        'landing_id' => 999999,
        'phone' => '+38640123456',
    ])->assertUnprocessable();

    $this->postJson('/api/leads', [
        'landing_id' => $scenario['landing']->id,
        'phone' => str_repeat('1', 33),
    ])->assertUnprocessable();
});

test('a lead without a name uses the thanks page fallback', function () {
    Queue::fake();

    $scenario = trackerLanding();

    $response = $this->postJson('/api/leads', [
        'landing_id' => $scenario['landing']->id,
        'phone' => '+38640123456',
    ])->assertOk();

    $lead = Lead::query()->firstOrFail();

    expect($lead->name)->toBeNull();

    $this->get($response->json('redirect'))
        ->assertOk()
        ->assertSee('spoštovani kupec');
});

test('the thanks page speaks the language of the offer', function (string $language, string $heading, string $order) {
    Queue::fake();

    $scenario = trackerLanding([], ['language' => $language]);
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
        'name' => 'Ana',
    ]);

    $url = URL::temporarySignedRoute('landing.thanks', now()->addHours(2), ['lead' => $lead->id]);

    $this->get($url)
        ->assertOk()
        ->assertSee('<html lang="'.$language.'">', false)
        ->assertSee($heading)
        ->assertSee($order);
})->with([
    ['de', 'Vielen Dank, Ana!', 'Ihre Bestellung'],
    ['en', 'Thank you, Ana!', 'Your order'],
    ['ru', 'Спасибо, Ana!', 'Ваш заказ'],
    ['sl', 'Hvala, Ana!', 'Vaše naročilo'],
]);

test('an untranslated offer language falls back to english on the thanks page', function () {
    $scenario = trackerLanding([], ['language' => 'it']);
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
        'name' => 'Ana',
    ]);

    $url = URL::temporarySignedRoute('landing.thanks', now()->addHours(2), ['lead' => $lead->id]);

    $this->get($url)
        ->assertOk()
        ->assertSee('<html lang="en">', false)
        ->assertSee('Thank you, Ana!');
});

test('the thanks page rejects an unsigned link', function () {
    $scenario = trackerLanding();
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $this->get(route('landing.thanks', $lead))->assertForbidden();
});

test('the thanks page accepts a signed link', function () {
    $scenario = trackerLanding();
    $lead = Lead::factory()->create([
        'landing_id' => $scenario['landing']->id,
        'offer_id' => $scenario['offer']->id,
    ]);

    $url = URL::temporarySignedRoute('landing.thanks', now()->addHours(2), ['lead' => $lead->id]);

    $this->get($url)->assertOk()->assertSee($lead->phone);
});
