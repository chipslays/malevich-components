<?php

return [

    // Application templates created by make:malevich and malevich:add.
    'path' => resource_path('views/components'),
    'prefix' => null,

    /*
    |--------------------------------------------------------------------------
    | Component Playground
    |--------------------------------------------------------------------------
    |
    | Enable with MALEVICH_PLAYGROUND=true in a local environment.
    | Preview assets live inside the sandboxed canvas. "head" replaces Vite
    | discovery with trusted Blade markup. "scripts" enables project JS there.
    | "asset_origins" adds permitted HTTP(S) sources for styles, fonts and media.
    |
    */

    'playground' => [
        'enabled' => env('MALEVICH_PLAYGROUND', false),
        'path' => 'malevich',
        'middleware' => [],
        'include_plain' => false,
        'head' => null,
        'vite_entries' => null,
        'scripts' => false,
        'asset_origins' => [],
    ],

];
