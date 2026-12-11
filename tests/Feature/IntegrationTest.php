<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Malevich\Components\Playground\Playground;
use Malevich\MalevichServiceProvider;

it('discovers ready-to-use components and renders examples through the playground', function () {
    $playground = Playground::make();
    $components = $playground->components();

    expect($components)->toHaveKeys(['malevich::button', 'malevich::button.group', 'malevich::input', 'malevich::field'])
        ->not->toHaveKey('malevich::button.index')
        ->not->toHaveKey('malevich::primitive');

    $group = $playground->sheet('malevich::button.group', $components['malevich::button.group'])['default'];
    expect($group->error)->toBeNull()
        ->and($group->html)->toContain('role="group"', 'bg-secondary-50');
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
    $path = config_path('malevich-components.php');

    try {
        $this->artisan('vendor:publish', ['--tag' => 'malevich:components-config'])->assertSuccessful();

        expect($path)->toBeFile()
            ->and(config('malevich-components.path'))->toBe(resource_path('views/components'))
            ->and(Artisan::all())->toHaveKeys(['malevich:add', 'make:malevich', 'malevich:lint']);
    } finally {
        @unlink($path);
    }
});
