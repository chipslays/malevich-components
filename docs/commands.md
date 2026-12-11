# Component commands and settings

| Command | What it does |
| --- | --- |
| `php artisan malevich:add button input` | Copies complete components and their dependencies into your app. |
| `php artisan malevich:lint` | [Checks option values in Blade files](lint.md). |
| `php artisan vendor:publish --tag=malevich:components-config` | Publishes `config/malevich/components.php`. |
| `php artisan vendor:publish --tag=malevich:primitive` | Publishes the [unstyled primitive](primitive.md) for a local override. |
| `php artisan vendor:publish --tag=malevich:theme` | Publishes the Tailwind theme tokens. |

## Configuration

| Key in `config/malevich/components.php` | Default | What it controls |
| --- | --- | --- |
| `playground.enabled` | `env('MALEVICH_PLAYGROUND', false)` | Enable the [playground](playground.md) in a local environment. |
| `playground.path` | `malevich` | The playground's URL path. |
| `playground.middleware` | `[]` | Additional middleware for the page and preview API. Both use the `web` group. |
| `playground.include_plain` | `false` | Include ordinary anonymous Blade components. |
| `playground.head` | `null` | Blade head markup for the isolated canvas. The default loads the app's Vite entries. |
| `playground.vite_entries` | `null` | Override the detected Vite entry list. |
| `playground.scripts` | `false` | Run project scripts inside the preview canvas. |
| `playground.asset_origins` | `[]` | Extra HTTP(S) origins for canvas assets. |

Read these settings in PHP with keys such as `config('malevich.components.playground.path')`. Playground settings from `config/malevich-components.php` still apply when they are absent from `config/malevich/components.php`.

## Application templates

`malevich:add` shares the destination and tag namespace configured by core for `make:malevich`. Set `path` and `prefix` in `config/malevich.php`. If you previously configured these in the components package's config, move the two keys into `config/malevich.php` and rebuild the config cache.

~~~php
// config/malevich.php
'path' => resource_path('views/ui'),
'prefix' => 'ui',
~~~

With this configuration, the copied file `resources/views/ui/button.blade.php` renders as `<x-ui::button>`. Package-managed templates still use the `malevich::` namespace.
