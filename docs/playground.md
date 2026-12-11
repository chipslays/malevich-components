# Component Playground

Set `MALEVICH_PLAYGROUND=true` in the .env file of a Laravel application running with `APP_ENV=local`. Open `/malevich`. The package Workbench enables it when you run `composer serve`.

## Develop a component

1. Pick a component in the catalogue. Press / or Ctrl/⌘ + K to search, then Enter to open the first match. Star components you revisit often.
2. Use **Options** for declared Malevich option values and **Props** for declared props or custom attributes such as class and aria-label. Values can be text, booleans, numbers, JSON, or null.
3. Use **Content** to switch between the component's example, an empty component, and editable slots. Add named slots, set their class, and insert a nested component from the catalogue.
4. Choose a viewport width in the preview toolbar. Open **Canvas settings** to change the theme, background, or placement. Turn off **Live preview** to apply a set of edits together with **Render** or Shift + R.
5. Save a preset to return to a particular state. Drafts, favorites, and presets are stored in the current browser.

**Variants** compares the values of one option or the combinations of two options. The grid renders one page at a time and uses the rest of the current controls. **Use** loads a variant into the main preview.

## Inspect a render

| Panel | What it shows |
| --- | --- |
| Blade | The actual invocation assembled from the controls. Use **Copy Blade** in the top bar to paste it into your project. |
| HTML | Server-rendered HTML. Enable **Class trace** to see how Malevich picked option values and assembled class lists. |
| Element | Use **Pick element** and click a node inside the canvas to see its attributes, dimensions, and computed styles. Escape cancels picking. |
| Console | Render warnings and errors, browser logs, blocked navigation and failed assets. |

The canvas footer shows the iframe viewport, server render time, and HTML size.

## Catalogue and examples

The default catalogue discovers anonymous Blade components with Malevich declarations and uses the same static option scan as [malevich:lint](lint.md). Set `playground.include_plain` to true to include other anonymous Blade components in Laravel's registered component paths. The library's unstyled primitive is excluded.

Place a component invocation in the first Blade comment to define its usage example. The following example sets a prop and fills a named slot in `alert.blade.php`.

~~~blade
{{--
    <x-alert color="red">
        <x-slot:title>Payment failed</x-slot:title>
        Your card was declined.
    </x-alert>
--}}
~~~

The **Usage example** mode renders the invocation from that trusted project file and applies overrides from the controls. **Edit slots** starts from the example's slot text and treats edits as plain text. A component without an example starts with its name as the default slot content.

## Preview assets

The canvas loads Laravel Vite's CSS entries when the dev server is running or a build is available. The playground detects literal input entries in vite.config.js or vite.config.ts and their common variants. Use `playground.vite_entries` for dynamic configurations or a custom entry list. Set `playground.head` to Blade markup for the canvas head when loading styles outside Vite.

~~~php
// config/malevich/components.php
'playground' => [
    'head' => '<link rel="stylesheet" href="/css/app.css">',
],
~~~

To test browser behavior, set `playground.scripts` to true. This enables scripts from the configured head and Vite entries inside the canvas. The canvas has an opaque browser origin and ES modules must be served with CORS headers that permit it. Scripts that evaluate strings need a CSP-compatible build. The Vite dev client can connect to its own development server. To load fonts or other assets from an additional origin referenced by stylesheet rules, list the origin in `playground.asset_origins`.

The canvas applies the `dark` class to its document root. Tailwind projects can use the following class-based dark variant.

~~~css
@custom-variant dark (&:where(.dark, .dark *));
~~~

## Access and isolation

Playground routes require a local environment and explicit opt-in. The preview endpoint uses Laravel's web middleware and requires a valid session token and JSON POST. Configure extra middleware such as `playground.middleware = ['auth']` when needed. The preview API accepts bounded batches and component names from the catalogue.

The canvas runs in a sandboxed iframe with a restricted Content Security Policy. The workspace and canvas have separate styles and DOM. Form submissions, external navigation and pop-ups are blocked. The editor accepts typed data, plain slot text, and references to existing components. The app's component templates and file-based examples run as Blade on the server.

Set `playground.path` to change the URL. Refresh Laravel's route and config caches after deployment configuration changes. See [all component settings](commands.md#configuration).
