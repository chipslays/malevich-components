<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Malevich\Components\ComponentsServiceProvider;
use Malevich\Components\Playground\Playground;
use Malevich\Components\Playground\PreviewRenderer;
use Malevich\MalevichServiceProvider;

it('discovers ready-to-use components and renders examples through the playground', function () {
    $playground = Playground::make();
    $components = $playground->components();

    expect($components)->toHaveKeys(['malevich::button', 'malevich::button.group', 'malevich::input', 'malevich::field'])
        ->not->toHaveKey('malevich::button.index')
        ->not->toHaveKey('malevich::primitive');

    $component = $components['malevich::button.group'];
    $example = $playground->describe('malevich::button.group', $component['file'], $component['options']);
    $group = (new PreviewRenderer)->render('malevich::button.group', $components, [], $example, false);
    expect($group['error'])->toBeNull()
        ->and($group['html'])->toContain('role="group"', 'bg-secondary-50');
});

it('registers the library only under the Malevich namespace', function () {
    expect(fn () => $this->render('<x-field />'))
        ->toThrow(InvalidArgumentException::class, 'Unable to locate a class or view for component [field]');

    expect($this->render('<x-malevich::input label="Email" />'))->toContain('<label', 'Email', '<input');
});

it('renders and scans library templates with custom directive names', function () {
    config([
        'malevich.options' => [],
        'malevich.directives.attributes' => 'paint',
        'malevich.directives.base' => 'always',
        'malevich.directives.option' => 'axis',
        'malevich.directives.cases' => 'palette',
    ]);
    (new MalevichServiceProvider(app()))->boot();

    $playground = Playground::make();
    $components = $playground->components();
    expect($components['malevich::button']['options']['variant'])->toContain('solid', 'soft')
        ->and($components['malevich::field']['options'])->toBe([])
        ->and($this->render('<x-malevich::button>Save</x-malevich::button><x-malevich::input label="Email" />'))
        ->toContain('bg-primary-600', 'Save', '<label', 'Email', '<input');

    Blade::directive('base', fn () => 'application directive');
    expect(Blade::compileString('@base("app")'))->toBe('application directive');
});

it('publishes its own configuration and registers the component commands', function () {
    $path = config_path('malevich/components.php');

    try {
        $this->artisan('vendor:publish', ['--tag' => 'malevich:components-config'])->assertSuccessful();

        expect($path)->toBeFile()
            ->and(config('malevich.components.path'))->toBe(resource_path('views/components'))
            ->and(config('malevich.options'))->toContain('size')
            ->and(Artisan::all())->toHaveKeys(['malevich:add', 'make:malevich', 'malevich:lint']);
    } finally {
        @unlink($path);
    }
});

it('uses legacy configuration as a fallback and prefers the new keys', function () {
    config([
        'malevich-components' => [
            'path' => resource_path('views/legacy'),
            'prefix' => 'legacy',
            'playground' => [
                'path' => 'legacy-preview',
                'enabled' => true,
                'middleware' => ['legacy-one', 'legacy-two'],
            ],
        ],
        'malevich.components' => [
            'prefix' => null,
            'playground' => [
                'enabled' => false,
                'middleware' => [],
            ],
        ],
    ]);

    (new ComponentsServiceProvider(app()))->register();

    expect(config('malevich.components.path'))->toBe(resource_path('views/legacy'))
        ->and(config('malevich.components.prefix'))->toBeNull()
        ->and(config('malevich.components.playground.path'))->toBe('legacy-preview')
        ->and(config('malevich.components.playground.enabled'))->toBeFalse()
        ->and(config('malevich.components.playground.middleware'))->toBe([])
        ->and(config('malevich.components.playground.asset_origins'))->toBe([]);
});
