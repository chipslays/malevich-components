<?php

namespace Workbench\App\Providers;

use Illuminate\Support\ServiceProvider;

/** Configure the demo without changing consumer defaults. */
class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config([
            'malevich.data_attributes' => true,
            'malevich.components.playground.enabled' => true,
            'malevich.components.playground.scripts' => true,
            'view.cache' => false,
            // No Vite build here, so Tailwind comes from a CDN. In an app the playground loads its own Vite entries.
            // Class-based dark mode, so the playground's dark / light buttons switch the components too.
            'malevich.components.playground.head' => '<script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>'
                // The same theme tokens an app gets from `vendor:publish --tag=malevich:theme`.
                .'<style type="text/tailwindcss">@custom-variant dark (&:where(.dark, .dark *));'
                .file_get_contents(__DIR__.'/../../../resources/css/theme.css').'</style>',
        ]);
    }
}
