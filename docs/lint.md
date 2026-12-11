# Linting Blade component calls

`malevich:lint` checks statically readable values in your project Blade files. Run it from a Laravel application with `malevich/components` installed.

```bash
php artisan malevich:lint
```

```text
  ✗ resources/views/settings.blade.php:14  <x-button>
    variant [primay] is not defined; expected one of: primary, outline, ghost. Did you mean [primary]?

   ERROR  1 problem in 212 tags of 9 components.
```

It reads your components without running them, collects the values every option accepts, and checks every `<x-...>` tag in your views.

```bash
php artisan malevich:lint resources/views/admin   # only some folders or files
```

### In CI

The command exits with code `1` when it finds a problem, so it can fail a build. With `--format=github` the problems appear right on the pull request:

```yaml
# .github/workflows/ci.yml
- run: php artisan malevich:lint --format=github
```

### What it can and can't check

It never guesses - what it can't read for sure, it skips:

- Literal values are checked: `variant="primary"`. Bound and echoed ones are not: `:variant="$v"`, `variant="{{ $v }}"`.
- A class map that isn't written out (`@variant($variants)`) turns off the check for that option. An `@option($name, ...)` or a conditional partial (`@includeIf`) turns it off for the whole component.
- A map that is a plain string (`@color('text-red-500')`) accepts any value.

So a clean run means "no typos in what can be checked" - and with written-out class maps that is nearly everything.
