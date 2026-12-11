<?php

declare(strict_types=1);

namespace Malevich\Components;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Malevich\Components\Console\Commands\AddCommand;
use Malevich\Components\Console\Commands\LintCommand;
use Malevich\Components\Console\Commands\MakeCommand;
use Malevich\Components\Playground\Playground;
use Malevich\Components\Support\Template;
use Malevich\Malevich;

final class ComponentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/malevich-components.php', 'malevich-components');
    }

    public function boot(): void
    {
        Malevich::prepareBladeSourceUsing(Template::prepare(...));

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'malevich');
        Blade::anonymousComponentNamespace('malevich::components', 'malevich');

        $path = config('malevich-components.path');

        if (is_string($path) && is_dir($path)) {
            Blade::anonymousComponentPath($path, config('malevich-components.prefix') ?: null);
        }

        $this->app->booted(function (): void {
            if (Playground::enabled() && ! $this->app->routesAreCached()) {
                Playground::routes();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([AddCommand::class, MakeCommand::class, LintCommand::class]);

            $this->publishes([
                __DIR__.'/../config/malevich-components.php' => config_path('malevich-components.php'),
            ], 'malevich:components-config');

            $this->publishes([
                __DIR__.'/../resources/views/components/primitive.blade.php' => resource_path('views/vendor/malevich/components/primitive.blade.php'),
            ], 'malevich:primitive');

            $this->publishes([
                __DIR__.'/../resources/css/theme.css' => resource_path('css/vendor/malevich.css'),
            ], 'malevich:theme');
        }
    }
}
