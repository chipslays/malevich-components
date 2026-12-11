# The unstyled primitive

`malevich/components` provides `<x-malevich::primitive>` as an unstyled root for components that support several HTML elements. It handles links, buttons, and their disabled state.

```blade
{{-- resources/views/components/button.blade.php --}}
@props(['as' => 'button', 'variant' => 'primary', 'size' => 'md'])

@base('inline-flex items-center justify-center rounded-lg font-medium data-disabled:opacity-50')

@variant([
    'primary' => 'bg-black text-white',
    'outline' => 'border border-gray-300',
])

@size([
    'sm' => 'h-8 px-3 text-sm',
    'md' => 'h-10 px-4',
])

<x-malevich::primitive :as="$as" @attributes>
    {{ $slot }}
</x-malevich::primitive>
```

Your button now does all of this for free:

```blade
<x-button>Save</x-button>
<x-button type="submit">Send</x-button>
<x-button href="/pricing" variant="outline">Pricing</x-button>
<x-button href="https://laravel.com" target="_blank">Docs</x-button>
<x-button href="/pricing" disabled>Soon</x-button>
<x-button as="span">Not interactive</x-button>
```

```html
<button class="..." type="button">Save</button>
<button class="..." type="submit">Send</button>
<a class="..." href="/pricing">Pricing</a>
<a class="..." href="https://laravel.com" target="_blank" rel="noopener noreferrer">Docs</a>
<a class="..." data-disabled="" aria-disabled="true" tabindex="-1">Soon</a>
<span class="...">Not interactive</span>
```

## What it does

| You write | You get | Why |
|---|---|---|
| `as="section"` | `<section>` | Any tag. The default is `div`. |
| `href="/home"` | `<a href="/home">` | Anything with a link is a link. |
| `as="button" href="/home"` | `<a href="/home">` | So `<x-button href="...">` just works. |
| `as="button"` | `<button type="button">` | A plain `<button>` in a form submits it. Pass `type="submit"` when you want that. |
| `href="..." target="_blank"` | `+ rel="noopener noreferrer"` | Safe external links. |
| `as="button" disabled` | `<button disabled data-disabled>` | Native `disabled` where HTML supports it. |
| `href="..." disabled` | `<a aria-disabled="true" tabindex="-1" data-disabled>` | Links can't be disabled, so the `href` is removed and screen readers are told. |
| `as="img" src="..."` | `<img src="..." />` | Void elements are self-closing. |
| `as="script"`, `as="div onclick=..."` | an exception | Only valid, safe tag names are accepted - `as` may come from data. |

Every other attribute (`class`, `id`, `wire:*`, `x-*`, ...) is passed through, and attributes you set always win over these defaults.

**Style `data-disabled`, not `:disabled`.** A disabled element always gets `data-disabled`, link or button. One rule styles both:

```blade
@base('data-disabled:pointer-events-none data-disabled:opacity-50')
```

## How the props travel

- **`as`** is a prop of your button with the default `'button'`, passed on with `:as="$as"`. That's what lets users write `<x-button as="span">`.
- **`href`, `target`, `disabled`, `type`** are *not* in your `@props`. They travel through `@attributes` to the primitive, which knows what to do with them.
- If you do put one of them in `@props` (say, to use `$disabled` in a `@compound`), pass it on yourself: `<x-malevich::primitive :as="$as" :disabled="$disabled" @attributes>`.

## Changing the primitive

Want other defaults? Publish it and edit your copy:

```bash
php artisan vendor:publish --tag=malevich:primitive
```

The file lands in `resources/views/vendor/malevich/components`. Your copy replaces the original, the tag stays `<x-malevich::primitive>`. Delete the file to go back.

> [!NOTE]
> A published copy no longer gets updates from the package. Publish only what you really want to change.
