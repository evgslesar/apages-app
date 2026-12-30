<?php

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Jobs\BuildLandingJob;
use App\Jobs\SendLeadToNetworkJob;
use App\Models\Landing;
use App\Models\Lead;
use App\Models\User;
use App\Services\LandingBuilderService;
use App\Services\LandingCacheInvalidator;
use App\Services\TailwindCompiler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

test('the preview requires an authenticated user', function () {
    $scenario = trackerLanding();
    $url = route('landing.preview', $scenario['landing']->slug);

    $this->get($url)->assertRedirect(route('filament.admin.auth.login'));

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('');

    $this->actingAs(User::factory()->create())->get($url)->assertOk();
});

test('the warm command queues a build for every landing', function () {
    Queue::fake();

    $landings = Landing::factory()->count(3)->create();

    $this->artisan('landings:warm')
        ->expectsOutputToContain('В очереди')
        ->assertSuccessful();

    Queue::assertPushed(BuildLandingJob::class, 3);
    Queue::assertPushed(
        BuildLandingJob::class,
        fn (BuildLandingJob $job): bool => $job->landingId === $landings->first()->id,
    );
});

test('the warm command can rebuild the cache synchronously', function () {
    $scenario = trackerLanding();

    $this->mock(TailwindCompiler::class)->shouldReceive('compile')->once()->andReturn('/* warm-css */');

    $this->artisan('landings:warm', ['--sync' => true])
        ->expectsOutputToContain('Собран')
        ->assertSuccessful();

    $payload = Cache::get(LandingCacheInvalidator::cacheKey($scenario['landing']->slug));

    expect($payload)->toBeArray()
        ->and($payload['css'])->toBe('/* warm-css */');
});

test('the build job ignores a landing deleted before it runs', function () {
    $scenario = trackerLanding();
    $landing = $scenario['landing'];

    $landing->delete();

    (new BuildLandingJob($landing->id))->handle(app(LandingBuilderService::class));

    expect(Cache::has(LandingCacheInvalidator::cacheKey($landing->slug)))->toBeFalse();
});

test('the row retry action re-queues a failed lead', function () {
    Queue::fake();
    $this->actingAs(User::factory()->admin()->create());

    $landing = Landing::factory()->create();
    $failed = Lead::factory()->create(['landing_id' => $landing->id, 'status' => 'failed', 'attempts' => 2]);
    $sent = Lead::factory()->create(['landing_id' => $landing->id, 'status' => 'sent']);

    Livewire::test(ListLeads::class)
        ->assertTableActionHidden('retry', $sent)
        ->callTableAction('retry', $failed)
        ->assertHasNoTableActionErrors();

    expect($failed->fresh()->status)->toBe('pending');

    Queue::assertPushed(SendLeadToNetworkJob::class, function (SendLeadToNetworkJob $job) use ($failed): bool {
        return $job->lead->is($failed);
    });
});

test('the bulk retry action only re-queues failed leads', function () {
    Queue::fake();
    $this->actingAs(User::factory()->admin()->create());

    $landing = Landing::factory()->create();
    $failed = Lead::factory()->create(['landing_id' => $landing->id, 'status' => 'failed']);
    $sent = Lead::factory()->create(['landing_id' => $landing->id, 'status' => 'sent']);
    $pending = Lead::factory()->create(['landing_id' => $landing->id, 'status' => 'pending']);

    Livewire::test(ListLeads::class)
        ->callTableBulkAction('retrySelected', [$failed, $sent, $pending])
        ->assertHasNoTableBulkActionErrors();

    expect($failed->fresh()->status)->toBe('pending')
        ->and($sent->fresh()->status)->toBe('sent')
        ->and($pending->fresh()->status)->toBe('pending');

    Queue::assertPushed(SendLeadToNetworkJob::class, 1);
});
