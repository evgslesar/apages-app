<?php

use App\Services\CssObfuscatorService;
use App\Services\LandingBuilderService;
use App\Services\TailwindCompiler;

test('utility classes are rewritten in the chunks and the stylesheet', function () {
    $result = (new CssObfuscatorService)->obfuscate(
        ['<div class="bg-red-600 p-6">Offer</div>'],
        '.bg-red-600{background-color:#dc2626}.p-6{padding:1.5rem}',
        'seed-one',
    );

    expect($result['map'])->toHaveKeys(['bg-red-600', 'p-6'])
        ->and($result['chunks'][0])->toMatch('/^<div class="c[0-9a-f]{6} c[0-9a-f]{6}">Offer<\/div>$/')
        ->and($result['css'])->toContain('.'.$result['map']['bg-red-600'].'{')
        ->and($result['css'])->toContain('.'.$result['map']['p-6'].'{')
        ->and($result['css'])->not->toContain('.bg-red-600')
        ->and($result['css'])->not->toContain('.p-6');
});

test('escaped tailwind selectors are matched and replaced', function () {
    $css = '.hover\:bg-red-700:hover{background:#b91c1c}'
        .'.w-1\/2{width:50%}'
        .'.\32 xl\:flex{display:flex}'
        .'.text-\[\#ff0000\]{color:#ff0000}'
        .'.p-1\.5{padding:.375rem}';

    $html = '<div class="hover:bg-red-700 w-1/2 2xl:flex text-[#ff0000] p-1.5"></div>';

    $result = (new CssObfuscatorService)->obfuscate([$html], $css, 'seed-two');

    foreach (['hover:bg-red-700', 'w-1/2', '2xl:flex', 'text-[#ff0000]', 'p-1.5'] as $class) {
        expect($result['map'])->toHaveKey($class)
            ->and($result['css'])->toContain('.'.$result['map'][$class]);
    }

    expect($result['css'])->not->toContain('hover\:bg-red-700')
        ->and($result['css'])->not->toContain('w-1\/2')
        ->and($result['css'])->not->toContain('\32 xl\:flex')
        ->and($result['css'])->not->toContain('text-\[\#ff0000\]')
        ->and($result['css'])->not->toContain('p-1\.5');
});

test('classes prefixed with js- keep their names', function () {
    $result = (new CssObfuscatorService)->obfuscate(
        ['<div class="js-timer bg-red-600" data-js="js-roulette"></div>'],
        '.js-timer{display:none}.bg-red-600{background:#dc2626}',
        'seed-three',
    );

    expect($result['map'])->not->toHaveKey('js-timer')
        ->and($result['chunks'][0])->toContain('js-timer')
        ->and($result['chunks'][0])->toContain('data-js="js-roulette"')
        ->and($result['chunks'][0])->not->toContain('bg-red-600')
        ->and($result['css'])->toContain('.js-timer');
});

test('class bindings of frontend frameworks are left alone', function () {
    $result = (new CssObfuscatorService)->obfuscate(
        ['<div class="bg-red-600" :class="{ \'p-6\': open }" x-bind:class="extra"></div>'],
        '.bg-red-600{background:#dc2626}.p-6{padding:1.5rem}',
        'seed-binding',
    );

    expect($result['chunks'][0])->toContain(':class="{ \'p-6\': open }"')
        ->and($result['chunks'][0])->toContain('x-bind:class="extra"')
        ->and($result['map'])->not->toHaveKey('p-6')
        ->and($result['css'])->toContain('.p-6');
});

test('the same seed gives the same output and a new seed gives new classes', function () {
    $chunks = ['<div class="bg-red-600 p-6">Offer</div>'];
    $css = '.bg-red-600{background:#dc2626}.p-6{padding:1.5rem}';

    $service = new CssObfuscatorService;
    $first = $service->obfuscate($chunks, $css, 'stable-seed');
    $second = $service->obfuscate($chunks, $css, 'stable-seed');
    $third = $service->obfuscate($chunks, $css, 'other-seed');

    expect($second)->toBe($first)
        ->and($third['map']['bg-red-600'])->not->toBe($first['map']['bg-red-600'])
        ->and($third['chunks'][0])->not->toBe($first['chunks'][0])
        ->and($third['css'])->not->toBe($first['css']);
});

test('the builder obfuscates and minifies when obfuscation is enabled', function () {
    $scenario = trackerLanding(['obfuscation_enabled' => true, 'obfuscation_seed' => 'builder-seed']);
    $scenario['story']->update(['content' => "<!-- build note -->\n<div class=\"bg-red-600 p-6\">Offer</div>"]);

    $this->mock(TailwindCompiler::class)
        ->shouldReceive('compile')
        ->once()
        ->andReturn('.bg-red-600{background:#dc2626}.p-6{padding:1.5rem}');

    $payload = app(LandingBuilderService::class)->build($scenario['landing']->fresh());

    expect($payload['chunks'][0])->toMatch('/class="c[0-9a-f]{6} c[0-9a-f]{6}"/')
        ->and($payload['chunks'][0])->not->toContain('bg-red-600')
        ->and($payload['chunks'][0])->not->toContain('build note')
        ->and($payload['css'])->not->toContain('.bg-red-600')
        ->and($payload['css'])->not->toContain('.p-6');
});

test('the builder keeps the original classes when obfuscation is disabled', function () {
    $scenario = trackerLanding(['obfuscation_enabled' => false]);
    $scenario['story']->update(['content' => '<div class="bg-red-600 p-6">Offer</div>']);

    $this->mock(TailwindCompiler::class)
        ->shouldReceive('compile')
        ->once()
        ->andReturn('.bg-red-600{background:#dc2626}.p-6{padding:1.5rem}');

    $payload = app(LandingBuilderService::class)->build($scenario['landing']->fresh());

    expect($payload['chunks'][0])->toContain('class="bg-red-600 p-6"')
        ->and($payload['css'])->toContain('.bg-red-600')
        ->and($payload['css'])->toContain('.p-6');
});
