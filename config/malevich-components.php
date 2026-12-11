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
    | A page that renders every component with every value of its options:
    | http://your-app.test/malevich. Disabled by default. Set
    | MALEVICH_PLAYGROUND=true in your local environment to enable it.
    |
    | head - HTML (Blade) for the page's <head>. When null, the page loads the
    |        same Vite entries as your app (the `input` of vite.config.js), so
    |        your theme, custom colors, fonts and JS apply to the previews.
    |        Set it when your CSS comes from somewhere else, e.g.
    |        '<link rel="stylesheet" href="/css/app.css">'.
    |
    */

    'playground' => [
        'enabled' => env('MALEVICH_PLAYGROUND', false),
        'path' => 'malevich',
        'middleware' => ['web'],
        'head' => null,
    ],

];
