<?php

use App\Models\User;

test('the home page links to the admin panel and lists landings', function () {
    $scenario = trackerLanding(['slug' => 'promo-one', 'domain' => 'promo.example.com']);

    $this->get('/')
        ->assertOk()
        ->assertSee('APages')
        ->assertSee(route('filament.admin.auth.login'), false)
        ->assertSee('promo-one')
        ->assertSee($scenario['offer']->name)
        ->assertSee(route('landing.preview', 'promo-one'), false)
        ->assertSee('https://promo.example.com', false)
        ->assertDontSee('Laravel');
});

test('the home page offers the dashboard to signed-in users', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/')
        ->assertOk()
        ->assertSee('Open admin panel')
        ->assertSee(route('filament.admin.pages.dashboard'), false)
        ->assertDontSee(route('filament.admin.auth.login'), false);
});

test('the home page invites creating a landing when none exist', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(route('filament.admin.resources.landings.create'), false);
});

test('the admin panel is branded as APages', function () {
    $this->get(route('filament.admin.auth.login'))
        ->assertOk()
        ->assertSee('APages')
        ->assertDontSee('Laravel');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('filament.admin.pages.dashboard'))
        ->assertOk()
        ->assertSee('APages')
        ->assertDontSee('Laravel')
        ->assertDontSee('fi-filament-info-widget')
        ->assertDontSee('filamentphp.com');
});
