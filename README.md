# Malevich Components

Ready-to-use Blade buttons and form controls for Laravel and Tailwind CSS 4. `malevich/components` provides all package Blade templates, including the unstyled primitive, along with the component commands and playground. The [Malevich core](https://packagist.org/packages/malevich/malevich) provides the Blade engine.

## Install

Requires Tailwind CSS 4 for styling, plus Laravel 12 starting at 12.75 on PHP 8.2 or later, or Laravel 13 starting at 13.45 on PHP 8.3 or later.

Use the install command once `malevich/components` 1.x and `malevich/malevich` 3.x are available on Packagist. To try the split packages before then, follow [Development](#development) below.

```bash
composer require 'malevich/components:1.*'
php artisan vendor:publish --tag=malevich:theme
```

Composer installs the core dependency, and Laravel discovers both service providers. Import the published theme and register the vendor templates as a Tailwind source in `resources/css/app.css`.

```css
@import 'tailwindcss';
@import './vendor/malevich.css';
@source '../../vendor/malevich/components/resources/views/components';
```

Rebuild your application's CSS. The vendor source path is relative to the CSS file. If you use a different CSS entry point, adjust the path to match. Keep the published theme in your app to customize its tokens.

## Use the components

```blade
<x-malevich::button>Save</x-malevich::button>

<x-malevich::button.group aria-label="View">
    <x-malevich::button variant="surface">List</x-malevich::button>
    <x-malevich::button>Board</x-malevich::button>
</x-malevich::button.group>

<x-malevich::input name="email" label="Email" type="email" />

<x-malevich::field for="country" label="Country">
    <select id="country" name="country"></select>
</x-malevich::field>
```

See the [component reference](COMPONENTS.md) for options, slots, form errors, and theme tokens. If you change Malevich's directive names, run `php artisan view:clear` to recompile cached templates.

## Copy and customize

```bash
php artisan malevich:add button input
```

The command copies the selected templates and their dependencies into the `path` in `config/malevich-components.php`, by default `resources/views/components`. `button` includes `button.group`, and `input` brings along `field` if needed. Use the tags printed by the command, such as `<x-button>` or `<x-ui::button>` with the `ui` prefix. Omit the names for an interactive picker. Use `--force` to replace an existing copy.

Copied files belong to your application. Give Tailwind access to their directory and keep the theme import. Package updates affect the ready-to-use `malevich::` tags, while updates to copied files are up to you.

## Component tools

- Run `php artisan make:malevich button` to scaffold your own Blade component or `php artisan malevich:lint` to check option values in your code. [Commands and configuration](docs/commands.md)
- Set `MALEVICH_PLAYGROUND=true` in your local application's `.env` and open `/malevich` to preview components. [Playground](docs/playground.md)
- Use `<x-malevich::primitive>` as an unstyled base for UI with a configurable HTML tag. [Primitive](docs/primitive.md)

## Development

Keep the two Git checkouts next to one another as `malevich/` and `components/`. With Composer 2.8 or later, run the following from `components/` to install dependencies and use the local core.

```bash
composer dev:link
composer check
composer serve
```

Open the [Workbench](http://127.0.0.1:8000/malevich) to preview the library. It loads Tailwind from a CDN. Edit the Blade files in `resources/views/components/` or the tokens in `resources/css/theme.css`, then refresh. PHP and Blade edits in `malevich/` are available on the next test run or Workbench reload. The same source templates are used by the package tags and `malevich:add`.

`composer check` runs Pint, PHPStan, and Pest. Use `composer test -- --filter KitInputTest` for a narrower run or `composer lint` to apply the style rules. To use a different local port, run `composer serve -- --port=8001`.

### Choose another core checkout

`dev:link` looks for `../malevich`. Set `MALEVICH_CORE_PATH` to link a different checkout.

```powershell
$env:MALEVICH_CORE_PATH = 'C:/path/to/malevich'
composer dev:link
```

```bash
MALEVICH_CORE_PATH=/path/to/malevich composer dev:link
```

The link uses ignored `composer.local.json` and `composer.local.lock` files with the regular `vendor` directory. Run `composer dev:link` again after moving a checkout or changing Composer dependencies or autoload rules. Composer uses an NTFS junction on Windows.

### Try the local packages in a Laravel app

For a development app alongside `malevich/` and `components/`, add these entries to its `composer.json`. Adjust the paths if your app is located elsewhere. The version overrides let the app resolve the local checkouts before their release tags exist.

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../malevich",
            "options": {"symlink": true, "versions": {"malevich/malevich": "3.0.0"}}
        },
        {
            "type": "path",
            "url": "../components",
            "options": {"symlink": true, "versions": {"malevich/components": "1.0.0"}}
        }
    ]
}
```

From the app, run `composer require 'malevich/components:1.*' --with-all-dependencies`, then follow [Install](#install) to publish the theme and configure Tailwind. For a core-only app, require `malevich/malevich:3.*` instead.

### Test against a published core

Once a compatible core release is available on Packagist, use `composer update` to switch an existing checkout back to the published dependency. For a fresh checkout targeting the published core, use `composer install`.

The regular CI workflow uses the published core. Use the **Local core integration** workflow with a core repository and ref to check an unreleased change on Windows and Linux.

## License

MIT. See [LICENSE.md](LICENSE.md).
