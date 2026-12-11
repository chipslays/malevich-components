<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Malevich\Components\Playground\Playground;
use Malevich\Malevich;

beforeEach(function () {
    Blade::anonymousComponentPath(__DIR__.'/../fixtures/playground', 'cat');
    app()->detectEnvironment(fn () => 'local');
    config(['malevich.components.playground.enabled' => true]);
    Playground::routes();

    $this->withSession(['_token' => 'preview-test-token'])->withHeader('X-CSRF-TOKEN', 'preview-test-token');
});

it('requires explicit opt-in and a local environment on both routes', function () {
    foreach (['production', 'staging', 'testing'] as $environment) {
        app()->detectEnvironment(fn () => $environment);
        expect(Playground::enabled())->toBeFalse();
        $this->get('/malevich')->assertNotFound();
    }

    app()->detectEnvironment(fn () => 'local');
    foreach ([false, 'false', null] as $disabled) {
        config(['malevich.components.playground.enabled' => $disabled]);
        $this->get('/malevich')->assertNotFound();
        $this->postJson('/malevich/preview', ['component' => 'cat::chip', 'cases' => [[]]])->assertNotFound();
    }
});

it('discovers component options, exposes props and slots, and keeps ordinary views opt-in', function () {
    $playground = Playground::make();
    $components = $playground->components();

    expect($components)->toHaveKeys(['cat::chip', 'cat::broken', 'cat::fresh', 'button'])
        ->not->toHaveKeys(['malevich::primitive', 'cat::plain'])
        ->and($components['cat::chip']['options'])->toBe(['variant' => ['solid', 'outline'], 'size' => ['sm', 'md']]);

    $describe = $playground->describe('cat::card', $components['cat::card']['file'], []);
    expect($describe['slots'])->toBe([
        'default' => ['text' => 'Your plan renews soon.', 'class' => ''],
        'title' => ['text' => 'Billing', 'class' => ''],
    ])->and($describe['props'])->toBe(['title' => ['type' => 'null', 'value' => null, 'required' => false]]);

    config(['malevich.components.playground.include_plain' => true]);
    expect($playground->components())->toHaveKey('cat::plain');
});

it('serves the workspace without eagerly rendering variants or adding project assets to the shell', function () {
    config(['malevich.components.playground.head' => '<link rel="stylesheet" href="/preview-only.css">']);
    $response = $this->get('/malevich?component=cat::chip')
        ->assertOk()
        ->assertSee('cat::broken')
        ->assertSee('sandbox="allow-scripts"', false)
        ->assertSee('Copy Blade')
        ->assertDontSee('<link rel="stylesheet" href="/preview-only.css">', false)
        ->assertDontSee('chip-outline chip-sm')
        ->assertHeader('Referrer-Policy', 'no-referrer');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->get('/malevich?component=cat::broken')->assertOk()->assertDontSee('Undefined variable');
    $this->get('/malevich?component=cat::fresh')->assertOk();
});

it('renders a bounded batch with independent diagnostics and failures', function () {
    $this->postJson('/malevich/preview', [
        'component' => 'cat::chip',
        'cases' => [[], ['values' => ['size' => 'sm', 'variant' => 'outline']], ['values' => ['size' => 'invalid']]],
    ])->assertOk()
        ->assertJsonPath('results.0.html', '<span class="chip-outline chip-md">New</span>')
        ->assertJsonPath('results.1.tag', '<x-cat::chip size="sm" variant="outline">New</x-cat::chip>')
        ->assertJsonPath('results.1.html', '<span class="chip-outline chip-sm">New</span>')
        ->assertJsonPath('results.2.warnings.0', 'Unknown option value for size.')
        ->assertJsonStructure(['results' => [['tag', 'html', 'error', 'ms', 'bytes', 'warnings']]]);

    $broken = $this->postJson('/malevich/preview', ['component' => 'cat::broken', 'cases' => [[]]])
        ->assertOk()
        ->assertJsonPath('results.0.html', null);

    expect($broken->json('results.0.error'))->toContain('$missing');
});

it('keeps the usage example props unless an option overrides them', function () {
    $components = Playground::make()->components();
    $button = Playground::make()->describe('malevich::button', $components['malevich::button']['file'], $components['malevich::button']['options']);
    expect($button['tag'])->toBe('<x-malevich::button variant="solid" color="primary">Continue</x-malevich::button>')
        ->and($button['exampleValues'])->toBe(['variant' => 'solid', 'color' => 'primary'])
        ->and($button['defaults']['size'])->toBe('md');

    $this->postJson('/malevich/preview', [
        'component' => 'malevich::button',
        'cases' => [[], ['values' => ['variant' => 'outline', 'size' => 'sm']]],
    ])->assertOk()
        ->assertJsonPath('results.0.tag', $button['tag'])
        ->assertJsonPath('results.1.tag', '<x-malevich::button variant="outline" size="sm" color="primary">Continue</x-malevich::button>');
});

it('passes typed props and escaped text as data and composes only registered components', function () {
    $response = $this->postJson('/malevich/preview', [
        'component' => 'cat::card',
        'cases' => [[
            'content' => 'slots',
            'attributes' => ['id' => '{{ 6 * 7 }}"', 'hidden' => true, ':class' => 'ignored'],
            'slots' => [
                'title' => ['text' => 'Billing', 'class' => 'underline'],
                'default' => ['text' => '{{ 6 * 7 }} <b> text', 'component' => 'cat::chip'],
                'footer' => ['component' => 'missing'],
            ],
        ]],
    ])->assertOk()
        ->assertJsonPath('results.0.error', null)
        ->assertJsonPath('results.0.warnings', ['Ignored attribute :class.', 'Nested component missing is unavailable.']);

    $html = $response->json('results.0.html');
    $tag = $response->json('results.0.tag');
    expect($html)->toContain('id="{{ 6 * 7 }}&quot;"', 'hidden="hidden"', '{{ 6 * 7 }} &lt;b&gt; text', '<span class="chip-solid chip-md"></span>', '<h3>Billing</h3>')
        ->and($tag)->toContain('&#123;&#123; 6 * 7 }} &lt;b&gt; text', '<x-cat::chip />')
        ->and(html_entity_decode(Blade::render($tag, deleteCachedView: true)))->toContain('{{ 6 * 7 }} <b> text');

    $this->postJson('/malevich/preview', [
        'component' => 'toggle',
        'cases' => [['values' => ['checked' => 'false'], 'content' => 'empty']],
    ])->assertJsonPath('results.0.tag', '<x-toggle :checked="false" />')
        ->assertJsonPath('results.0.html', '<span class="bg-gray-200"></span>');
});

it('emits the optional class trace without changing later renders', function () {
    expect(Malevich::isDebugging())->toBeFalse();

    $result = $this->postJson('/malevich/preview', ['component' => 'cat::chip', 'trace' => true, 'cases' => [[]]])->assertOk();
    expect($result->json('results.0.html'))->toContain('<!--', 'chip-outline', 'chip-md')
        ->and(Malevich::isDebugging())->toBeFalse();

    $this->postJson('/malevich/preview', ['component' => 'cat::chip', 'cases' => [[]]])
        ->assertJsonPath('results.0.html', '<span class="chip-outline chip-md">New</span>');

    Malevich::debug();

    $this->postJson('/malevich/preview', ['component' => 'cat::chip', 'cases' => [[]]])
        ->assertJsonPath('results.0.html', '<span class="chip-outline chip-md">New</span>');

    expect(Malevich::isDebugging())->toBeTrue();
});

it('rejects unknown components, executable input modes and oversized batches', function () {
    $this->postJson('/malevich/preview', ['component' => 'missing', 'cases' => [[]]])->assertNotFound();
    $this->postJson('/malevich/preview', ['component' => 'cat::chip', 'cases' => [['content' => 'blade']]])->assertUnprocessable();
    $this->postJson('/malevich/preview', ['component' => 'cat::chip', 'cases' => array_fill(0, 9, [])])->assertUnprocessable();
    $this->postJson('/malevich/preview', [
        'component' => 'cat::chip',
        'cases' => [['attributes' => ['title' => str_repeat('a', 5000)]]],
    ])->assertUnprocessable();
});

it('requires a JSON POST and checks the session token at the endpoint', function () {
    $this->get('/malevich/preview')->assertStatus(405);
    $this->post('/malevich/preview', ['component' => 'cat::chip'])->assertStatus(415);
    $this->withHeader('X-CSRF-TOKEN', 'invalid')
        ->postJson('/malevich/preview', ['component' => 'cat::chip', 'cases' => [[]]])
        ->assertStatus(419);
});

it('discovers Laravel Vite inputs and only includes files that exist', function () {
    $base = sys_get_temp_dir().'/malevich-vite-'.uniqid();
    File::makeDirectory("{$base}/resources/css", recursive: true);
    File::makeDirectory("{$base}/resources/js", recursive: true);
    File::put("{$base}/resources/css/site.css", '');
    File::put("{$base}/resources/js/app.js", '');

    try {
        expect(Playground::viteEntries($base))->toBe(['resources/js/app.js']);
        File::put("{$base}/vite.config.ts", "laravel({ input: ['resources/css/site.css', 'resources/js/app.js', 'resources/js/missing.js'] })");
        expect(Playground::viteEntries($base))->toBe(['resources/css/site.css', 'resources/js/app.js']);
    } finally {
        File::deleteDirectory($base);
    }
});
