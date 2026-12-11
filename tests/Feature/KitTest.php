<?php

use Illuminate\Filesystem\Filesystem;
use Malevich\Components\Playground\Playground;

function kitFiles(): array
{
    $files = [];

    foreach ((new Filesystem)->allFiles(dirname(__DIR__, 2).'/resources/views/components') as $file) {
        if (str_ends_with($file->getFilename(), '.blade.php') && $file->getRelativePathname() !== 'primitive.blade.php') {
            $name = str_replace(['/', '\\'], '.', substr($file->getRelativePathname(), 0, -strlen('.blade.php')));
            $files[$name] = [$file->getPathname(), $name];
        }
    }

    return $files;
}

describe('every component', function () {
    it('renders every value of every option', function (string $file, string $name) {
        $name = str_ends_with($name, '.index') ? substr($name, 0, -strlen('.index')) : $name;
        $component = Playground::make()->components()['malevich::'.$name] ?? null;

        expect($component['file'] ?? null)->toBe(realpath($file));

        foreach ($component['options'] as $option => $values) {
            foreach ($values as $value) {
                $binding = in_array($value, ['true', 'false'], true) ? $value : "'{$value}'";

                expect($this->render("<x-malevich::{$name} :{$option}=\"{$binding}\">Text</x-malevich::{$name}>"))
                    ->toContain('class="');
            }
        }
    })->with(fn () => kitFiles());

    it('has a usage example for the playground', function (string $file, string $name) {
        $name = str_ends_with($name, '.index') ? substr($name, 0, -strlen('.index')) : $name;

        expect(Playground::make()->describe('malevich::'.$name, $file, [])['hasExample'])->toBeTrue();
    })->with(fn () => kitFiles());
});

describe('button', function () {
    it('is a button, a link with href, and busy while loading', function () {
        expect($this->render('<x-malevich::button>Save</x-malevich::button>'))
            ->toContain('<button')->toContain('type="button"');

        expect($this->render('<x-malevich::button href="/pricing">Pricing</x-malevich::button>'))
            ->toContain('<a')->toContain('href="/pricing"');

        expect($this->render('<x-malevich::button loading>Saving</x-malevich::button>'))
            ->toContain('aria-busy="true"')->toContain('animate-spin')->toContain('pointer-events-none');
    });
});
