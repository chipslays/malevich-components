<?php

namespace Tests;

use Illuminate\Support\Facades\Blade;
use Malevich\Components\ComponentsServiceProvider;
use Malevich\Malevich;
use Malevich\MalevichServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ComponentsServiceProvider::class, MalevichServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('view.cache', false);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('m', 32)));
        $app['config']->set('session.driver', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Malevich::flush();
        Blade::anonymousComponentPath(__DIR__.'/fixtures/components');
    }

    protected function render(string $template, array $data = []): string
    {
        return trim(preg_replace('/\s+/', ' ', Blade::render($template, $data, deleteCachedView: true)));
    }
}
