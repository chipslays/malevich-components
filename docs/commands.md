# Component commands and settings

| Command | What it does |
| --- | --- |
| `php artisan malevich:add button input` | Copies complete components and their dependencies into your app. |
| `php artisan make:malevich button` | Scaffolds a new Blade component. |
| `php artisan malevich:lint` | [Checks option values in Blade files](lint.md). |
| `php artisan vendor:publish --tag=malevich:components-config` | Publishes `config/malevich/components.php`. |
| `php artisan vendor:publish --tag=malevich:primitive` | Publishes the [unstyled primitive](primitive.md) for a local override. |
| `php artisan vendor:publish --tag=malevich:theme` | Publishes the Tailwind theme tokens. |

## Configuration

| Key in `config/malevich/components.php` | Default | What it controls |
| --- | --- | --- |
| `path` | `resource_path('views/components')` | The application templates registered with Blade and the destination for `make:malevich` and `malevich:add`. |
| `prefix` | `null` | The namespace for application templates. Package-managed tags use `malevich::`. |
| `playground.enabled` | `env('MALEVICH_PLAYGROUND', false)` | Enable the [playground](playground.md) in a local environment. |
| `playground.path` | `malevich` | The playground's URL path. |
| `playground.middleware` | `[]` | Additional middleware for the page and preview API. Both use the `web` group. |
| `playground.include_plain` | `false` | Include ordinary anonymous Blade components. |
| `playground.head` | `null` | Blade head markup for the isolated canvas. The default loads the app's Vite entries. |
| `playground.vite_entries` | `null` | Override the detected Vite entry list. |
| `playground.scripts` | `false` | Run project scripts inside the preview canvas. |
| `playground.asset_origins` | `[]` | Extra HTTP(S) origins for canvas assets. |

Read these settings in PHP with keys such as `config('malevich.components.prefix')`. The core package publishes its own settings to `config/malevich.php`.

If you already have `config/malevich-components.php`, move it to `config/malevich/components.php` and keep its existing contents. Update any PHP calls that use the old `malevich-components.*` keys, then run `php artisan config:clear` (or rebuild the cache with `php artisan config:cache`). During migration, values in the old file still apply for keys absent from the new file.

## `make:malevich`

```bash
php artisan make:malevich button            # resources/views/components/button.blade.php
php artisan make:malevich forms/input       # resources/views/components/forms/input.blade.php
php artisan make:malevich button --force    # overwrite an existing file
```

The scaffold includes a usage example for the [playground](playground.md), a `@props` entry and an empty class map for each configured option, and an empty `@base`. Fill in the defaults and classes you need.

```blade
{{--
    <x-button>Button</x-button>
--}}

@props([
    'variant' => null,
    'size' => null,
    'color' => null,
])

@base('')

@variant([])

@size([])

@color([])

<div @attributes>
    {{ $slot }}
</div>
```

- It never overwrites an existing file without `--force`.
- `forms/input`, `forms.input` and `forms/input.blade.php` are the same.
- The folder is `path` in `config/malevich/components.php`. The command prints the tag to use.

### Which tag?

It depends on `prefix` in `config/malevich/components.php`:

| `prefix` | File | Tag |
|---|---|---|
| `null` (default) | `button.blade.php` | `<x-button>` |
| `null` | `forms/input.blade.php` | `<x-forms.input>` |
| `'ui'` | `button.blade.php` | `<x-ui::button>` |
| `'ui'` | `forms/input.blade.php` | `<x-ui::forms.input>` |

A prefix *adds* a tag. While the folder is `resources/views/components`, Laravel still serves `<x-button>` too. For prefixed tags only, give the components their own folder:

```php
// config/malevich.php
'components' => [
    'path' => resource_path('views/ui'),
    'prefix' => 'ui',
],
```

Now `resources/views/ui/button.blade.php` is `<x-ui::button>` and nothing else.
