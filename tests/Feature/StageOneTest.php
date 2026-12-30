<?php

use App\Filament\Resources\AffiliateNetworks\AffiliateNetworkResource;
use App\Filament\Resources\AffiliateNetworks\Pages\CreateAffiliateNetwork;
use App\Filament\Resources\AffiliateNetworks\Pages\EditAffiliateNetwork;
use App\Filament\Resources\Components\ComponentResource;
use App\Filament\Resources\Components\Pages\CreateComponent;
use App\Filament\Resources\Landings\LandingResource;
use App\Filament\Resources\Landings\Pages\CreateLanding;
use App\Filament\Resources\Landings\Pages\EditLanding;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Leads\Pages\CreateLead;
use App\Filament\Resources\Offers\OfferResource;
use App\Filament\Resources\Offers\Pages\CreateOffer;
use App\Filament\Resources\Stories\Pages\CreateStory;
use App\Filament\Resources\Stories\StoryResource;
use App\Filament\Resources\Verticals\Pages\CreateVertical;
use App\Filament\Resources\Verticals\VerticalResource;
use App\Models\AffiliateNetwork;
use App\Models\Component;
use App\Models\Landing;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\Story;
use App\Models\User;
use App\Models\Vertical;
use Database\Seeders\StageOneSeeder;
use Filament\Forms\Components\Select;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

$resources = [VerticalResource::class, AffiliateNetworkResource::class, OfferResource::class,
    ComponentResource::class, StoryResource::class, LandingResource::class, LeadResource::class];

dataset('stage one resources', array_combine($resources, $resources));

test('guests are redirected to admin login', function (string $resource) {
    $this->get($resource::getUrl('index'))->assertRedirect(route('filament.admin.auth.login'));
})->with('stage one resources');

test('non-admin users receive 403 from protected resources', function (string $resource) {
    $this->actingAs(User::factory()->create());

    $this->get($resource::getUrl('index'))->assertForbidden();
})->with('stage one resources');

test('administrators can open list create and edit pages', function (string $resource) {
    $this->actingAs(User::factory()->admin()->create());
    $model = $resource::getModel();
    $record = $model::factory()->create();

    $this->get($resource::getUrl('index'))->assertOk();
    $this->get($resource::getUrl('create'))->assertOk();
    $this->get($resource::getUrl('edit', ['record' => $record]))->assertOk();
})->with('stage one resources');

test('the admin form creates the complete landing chain and a local lead', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateVertical::class)->fillForm(['name' => 'Joints', 'slug' => 'joints'])
        ->call('create')->assertHasNoFormErrors();
    $vertical = Vertical::query()->where('slug', 'joints')->firstOrFail();
    Livewire::test(CreateAffiliateNetwork::class)->fillForm([
        'name' => 'TestNetwork', 'driver' => 'webhook', 'is_active' => true,
        'config' => '{"endpoint":"https://example.invalid/","options":{"timeout":10}}',
    ])->call('create')->assertHasNoFormErrors();
    $network = AffiliateNetwork::query()->where('name', 'TestNetwork')->firstOrFail();
    Livewire::test(CreateOffer::class)->fillForm([
        'vertical_id' => $vertical->id, 'affiliate_network_id' => $network->id,
        'name' => 'Chondrodox Slovenia Low Price', 'product_name' => 'Chondrodox',
        'geo' => 'SI', 'language' => 'sl', 'currency' => 'EUR',
        'price_old' => '59.90', 'price_new' => '29.90', 'network_config' => '{"offer_id":123}',
    ])->call('create')->assertHasNoFormErrors();
    $offer = Offer::query()->firstOrFail();
    Livewire::test(CreateComponent::class)->fillForm([
        'vertical_id' => $vertical->id, 'name' => 'Header', 'type' => 'header',
        'html_code' => '<header>{{product_name}}</header>', 'is_active' => true,
    ])->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateComponent::class)->fillForm([
        'vertical_id' => null, 'name' => 'Order form', 'type' => 'order_form',
        'html_code' => '<form><input name="phone"></form>', 'is_active' => true,
    ])->call('create')->assertHasNoFormErrors();
    $header = Component::query()->where('type', 'header')->firstOrFail();
    $form = Component::query()->where('type', 'order_form')->firstOrFail();
    Livewire::test(CreateStory::class)->fillForm([
        'vertical_id' => $vertical->id, 'name' => 'Joint story', 'title' => 'Demo story',
        'content' => '[[HEADER]]{{product_name}}[[CHUNK]][[ORDER_FORM]]', 'is_active' => true,
    ])->call('create')->assertHasNoFormErrors();
    $story = Story::query()->firstOrFail();
    Livewire::test(CreateLanding::class)->set('data.offer_id', $offer->id)
        ->set('data.loading_mode', 'chunks_timer')->fillForm([
            'story_id' => $story->id, 'slug' => 'chondrodox-demo',
            'components_map' => ['HEADER' => $header->id, 'ORDER_FORM' => $form->id],
            'loading_config' => ['delay_ms' => 3000], 'obfuscation_enabled' => true,
        ])->call('create')->assertHasNoFormErrors();
    $landing = Landing::query()->firstOrFail();
    Livewire::test(CreateLead::class)->set('data.landing_id', $landing->id)->fillForm([
        'name' => 'Demo Customer', 'phone' => '+38640123456', 'status' => 'pending',
        'extra_data' => '{"city":"Ljubljana"}', 'network_response' => '{"demo":true}', 'attempts' => 0,
    ])->call('create')->assertHasNoFormErrors();

    $this->assertDatabaseHas('landings', ['id' => $landing->id, 'offer_id' => $offer->id, 'story_id' => $story->id]);
    $this->assertDatabaseHas('leads', ['landing_id' => $landing->id, 'offer_id' => $offer->id, 'status' => 'pending']);
    expect($landing->components_map)->toBe(['HEADER' => $header->id, 'ORDER_FORM' => $form->id]);
    expect($landing->loading_config)->toBe(['delay_ms' => 3000]);
    expect($landing->obfuscation_seed)->toHaveLength(32);
    expect($offer->price_new)->toBe('29.90');
    expect($network->config)->toBe(['endpoint' => 'https://example.invalid/', 'options' => ['timeout' => 10]]);
    expect($vertical->offers->first()->is($offer))->toBeTrue();
    expect($network->offers->first()->is($offer))->toBeTrue();
    expect($landing->leads->first()->offer->is($offer))->toBeTrue();
});

test('story and component choices exclude incompatible and inactive records', function () {
    $this->actingAs(User::factory()->admin()->create());
    $offer = Offer::factory()->create();
    $story = Story::factory()->for($offer->vertical)->create();
    Story::factory()->create();
    Story::factory()->for($offer->vertical)->inactive()->create();
    $header = Component::factory()->for($offer->vertical)->create();
    $universal = Component::factory()->universal()->create();
    Component::factory()->create();
    Component::factory()->for($offer->vertical)->inactive()->create();
    Component::factory()->for($offer->vertical)->create(['type' => 'footer']);

    Livewire::test(CreateLanding::class)
        ->assertFormFieldExists('story_id', fn (Select $field): bool => $field->getOptions() === [])
        ->set('data.offer_id', $offer->id)
        ->assertFormFieldExists('story_id', fn (Select $field): bool => array_keys($field->getOptions()) === [$story->id])
        ->assertFormFieldExists('components_map.HEADER', function (Select $field) use ($header, $universal): bool {
            $keys = array_keys($field->getOptions());
            sort($keys);

            return $keys === [$header->id, $universal->id];
        });
});

test('loading modes display only their applicable fields', function (string $mode, bool $timer, bool $whitepage) {
    $this->actingAs(User::factory()->admin()->create());

    $component = Livewire::test(CreateLanding::class)->set('data.loading_mode', $mode);
    $component->assertFormFieldExists('loading_config.delay_ms', fn ($field): bool => $field->isVisible() === $timer);
    $component->assertFormFieldExists('whitepage_story_id', fn ($field): bool => $field->isVisible() === $whitepage);
})->with([
    'instant' => ['instant', false, false],
    'interaction' => ['chunks_interaction', false, false],
    'timer' => ['chunks_timer', true, false],
    'whitepage' => ['whitepage_swap', false, true],
]);

test('changing an offer clears the dependent selections', function () {
    $this->actingAs(User::factory()->admin()->create());
    $first = Landing::factory()->create();
    $second = Offer::factory()->create();
    $header = Component::factory()->for($first->offer->vertical)->create();

    Livewire::test(EditLanding::class, ['record' => $first->id])
        ->set('data.components_map.HEADER', $header->id)
        ->set('data.whitepage_story_id', $first->story_id)
        ->set('data.offer_id', $second->id)
        ->assertSet('data.story_id', null)->assertSet('data.whitepage_story_id', null)
        ->assertSet('data.components_map', LandingResource::emptyComponentMap());
});

test('cross-vertical stories are rejected through the landing form', function () {
    $this->actingAs(User::factory()->admin()->create());
    $offer = Offer::factory()->create();
    $wrongStory = Story::factory()->create();

    Livewire::test(CreateLanding::class)->set('data.offer_id', $offer->id)
        ->fillForm(['story_id' => $wrongStory->id, 'slug' => 'invalid-story'])
        ->call('create')->assertHasFormErrors(['story_id']);

    $this->assertDatabaseCount('landings', 0);
});

test('invalid component selections are rejected before persistence', function (string $case) {
    $offer = Offer::factory()->create();
    $story = Story::factory()->for($offer->vertical)->create();
    $component = match ($case) {
        'wrong vertical' => Component::factory()->create(),
        'wrong type' => Component::factory()->for($offer->vertical)->create(['type' => 'footer']),
        'inactive' => Component::factory()->for($offer->vertical)->inactive()->create(),
    };

    expect(fn () => Landing::factory()->create([
        'offer_id' => $offer->id, 'story_id' => $story->id,
        'components_map' => ['HEADER' => $component->id],
    ]))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('landings', 0);
})->with(['wrong vertical', 'wrong type', 'inactive']);

test('invalid chunk delays are rejected', function (mixed $delay) {
    expect(fn () => Landing::factory()->create([
        'loading_mode' => 'chunks_timer', 'loading_config' => ['delay_ms' => $delay],
    ]))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('landings', 0);
})->with(['missing' => [null], 'too short' => [99], 'too long' => [600001], 'text' => ['soon']]);

test('whitepage mode requires a story from the same vertical', function () {
    $landing = Landing::factory()->create();
    $wrong = Story::factory()->create();

    expect(fn () => $landing->update(['loading_mode' => 'whitepage_swap', 'whitepage_story_id' => $wrong->id]))
        ->toThrow(ValidationException::class);

    $this->assertDatabaseHas('landings', ['id' => $landing->id, 'loading_mode' => 'instant', 'whitepage_story_id' => null]);
});

test('editing to instant loading removes stale timer configuration', function () {
    $this->actingAs(User::factory()->admin()->create());
    $landing = Landing::factory()->create(['loading_mode' => 'chunks_timer', 'loading_config' => ['delay_ms' => 3000]]);

    Livewire::test(EditLanding::class, ['record' => $landing->id])->set('data.loading_mode', 'instant')
        ->call('save')->assertHasNoFormErrors();

    expect($landing->fresh()->loading_config)->toBeNull();
});

test('nested network configuration survives admin edits', function () {
    $this->actingAs(User::factory()->admin()->create());
    $network = AffiliateNetwork::factory()->create(['config' => ['options' => ['timeout' => 10]]]);

    Livewire::test(EditAffiliateNetwork::class, ['record' => $network->id])
        ->fillForm(['name' => 'Updated network'])->call('save')->assertHasNoFormErrors();

    expect($network->fresh()->config)->toBe(['options' => ['timeout' => 10]]);
    expect($network->toArray())->not->toHaveKey('config');
});

test('invalid JSON configuration is rejected in the admin form', function (string $json) {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateAffiliateNetwork::class)->fillForm([
        'name' => 'Invalid network', 'driver' => 'webhook', 'config' => $json,
    ])->call('create')->assertHasFormErrors(['config']);

    $this->assertDatabaseCount('affiliate_networks', 0);
})->with(['broken' => ['{broken'], 'scalar' => ['42'], 'null' => ['null']]);

test('duplicate landing slugs are rejected in the admin form', function () {
    $this->actingAs(User::factory()->admin()->create());
    $landing = Landing::factory()->create(['slug' => 'existing-slug']);

    Livewire::test(CreateLanding::class)->set('data.offer_id', $landing->offer_id)
        ->fillForm(['story_id' => $landing->story_id, 'slug' => 'existing-slug'])
        ->call('create')->assertHasFormErrors(['slug' => 'unique']);

    $this->assertDatabaseCount('landings', 1);
});

test('a lead cannot reference an offer other than its landing offer', function () {
    $landing = Landing::factory()->create();
    $wrongOffer = Offer::factory()->create();

    expect(fn () => Lead::factory()->for($landing)->create(['offer_id' => $wrongOffer->id]))
        ->toThrow(ValidationException::class);

    $this->assertDatabaseCount('leads', 0);
});

test('local sample data is repeatable and referenced records cannot be deleted in admin', function () {
    $this->actingAs(User::factory()->admin()->create());
    $this->seed(StageOneSeeder::class);

    $this->seed(StageOneSeeder::class);

    $this->assertDatabaseCount('verticals', 1);
    $this->assertDatabaseCount('affiliate_networks', 1);
    $this->assertDatabaseCount('offers', 1);
    $this->assertDatabaseCount('components', 2);
    $this->assertDatabaseCount('stories', 2);
    $this->assertDatabaseCount('landings', 1);
    $this->assertDatabaseCount('leads', 1);
    expect(VerticalResource::canDelete(Vertical::query()->firstOrFail()))->toBeFalse();
    expect(AffiliateNetworkResource::canDelete(AffiliateNetwork::query()->firstOrFail()))->toBeFalse();
    expect(OfferResource::canDelete(Offer::query()->firstOrFail()))->toBeFalse();
    expect(ComponentResource::canDelete(Component::query()->where('type', 'header')->firstOrFail()))->toBeFalse();
    expect(StoryResource::canDelete(Story::query()->where('name', 'Demo joint story')->firstOrFail()))->toBeFalse();
    expect(LandingResource::canDelete(Landing::query()->firstOrFail()))->toBeFalse();
    expect(LeadResource::canDelete(Lead::query()->firstOrFail()))->toBeTrue();
});
