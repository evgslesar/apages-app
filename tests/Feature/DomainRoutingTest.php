<?php

use App\Models\Lead;
use App\Services\TailwindCompiler;
use Illuminate\Support\Facades\Queue;

test('a parked domain serves the landing of its host at the root', function () {
    $scenario = trackerLanding(['domain' => 'promo.example.com']);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->get('http://promo.example.com/?subid=parked-sub')
        ->assertOk()
        ->assertSee('parked-sub|', false)
        ->assertSee('const apiBase = "";', false)
        ->assertDontSee('{{subid}}', false);
});

test('a parked domain keeps landing media relative to its own host', function () {
    $scenario = trackerLanding(['domain' => 'promo.example.com']);
    $scenario['story']->update([
        'content' => '<main><img src="{{media_base}}/media/proctowell/product.webp" alt=""></main>',
    ]);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->get('http://promo.example.com/')
        ->assertOk()
        ->assertSee('src="/media/proctowell/product.webp"', false)
        ->assertDontSee('{{media_base}}', false);
});

test('a parked domain never exposes the panel, the preview or the render endpoint', function () {
    $scenario = trackerLanding(['domain' => 'promo.example.com']);
    $slug = $scenario['landing']->slug;

    $this->get('http://promo.example.com/admin')->assertNotFound();
    $this->get('http://promo.example.com/admin/login')->assertNotFound();
    $this->get('http://promo.example.com/preview/'.$slug)->assertNotFound();
    $this->get('http://promo.example.com/render/'.$slug)->assertNotFound();
});

test('a host without a parked landing returns not found', function () {
    trackerLanding(['domain' => 'promo.example.com']);

    $this->get('http://unknown.example.com/')->assertNotFound();
    $this->get('http://unknown.example.com/api/leads')->assertNotFound();
});

test('domain lookup ignores the case of the stored value', function () {
    trackerLanding(['domain' => 'Promo.Example.COM']);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->get('http://promo.example.com/')->assertOk();
});

test('leads, chunks and the thanks page work natively on a parked domain', function () {
    Queue::fake();

    $scenario = trackerLanding(['domain' => 'promo.example.com']);
    $landing = $scenario['landing'];

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->get('http://promo.example.com/')->assertOk();

    $this->get('http://promo.example.com/api/c/'.$landing->slug.'/1?subid=chunk-sub')
        ->assertOk()
        ->assertSee('name="subid" value="chunk-sub"', false);

    $response = $this->postJson('http://promo.example.com/api/leads', [
        'landing_id' => $landing->id,
        'name' => 'Nina',
        'phone' => '+386 40 111 222',
        'subid' => 'parked-click',
    ])->assertOk();

    $lead = Lead::query()->firstOrFail();
    $redirect = (string) $response->json('redirect');

    expect($lead->subid)->toBe('parked-click')
        ->and(parse_url($redirect, PHP_URL_HOST))->toBe('promo.example.com');

    $this->get($redirect)
        ->assertOk()
        ->assertSee('Nina');
});

test('a parked domain cannot request chunks of another landing', function () {
    $other = trackerLanding(['slug' => 'other-landing']);

    trackerLanding(['domain' => 'promo.example.com']);

    $this->get('http://promo.example.com/api/c/'.$other['landing']->slug.'/1')->assertNotFound();
});

test('changing the parked domain invalidates the old and the new host', function () {
    $scenario = trackerLanding(['domain' => 'old.example.com']);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->twice()->andReturn('');

    $this->get('http://old.example.com/')->assertOk();
    $this->get('http://new.example.com/')->assertNotFound();

    $scenario['landing']->update(['domain' => 'new.example.com']);

    $this->get('http://old.example.com/')->assertNotFound();
    $this->get('http://new.example.com/')->assertOk();
});

test('renaming the slug refreshes the domain mapping', function () {
    $scenario = trackerLanding(['domain' => 'promo.example.com']);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->twice()->andReturn('');

    $this->get('http://promo.example.com/')->assertOk();

    $scenario['landing']->update(['slug' => 'renamed-landing']);

    $this->get('http://promo.example.com/')->assertOk();
});

test('the fresh flag does not trigger a rebuild on a parked domain', function () {
    $scenario = trackerLanding(['domain' => 'promo.example.com']);

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->get('http://promo.example.com/')->assertOk();

    $this->get('http://promo.example.com/?fresh=1&subid=second-visit')
        ->assertOk()
        ->assertSee('second-visit|', false);
});

test('the admin host is not routed through the parking guard', function () {
    $this->get('/')->assertOk();
});
