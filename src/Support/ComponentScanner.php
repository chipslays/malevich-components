<?php

declare(strict_types=1);

namespace Malevich\Components\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;
use Malevich\Malevich;
use Malevich\Support\BladeComponentPaths;
use Malevich\Support\ConstantExpression;
use Malevich\Support\TagScanner;

/**
 * Reads the options of every anonymous Blade component from its source,
 * without rendering it: which values each option accepts.
 *
 * Only literal declarations can be read. Whatever is not literal makes the
 * affected part unknown, and unknown parts are never checked - the result
 * may be incomplete, but it is never wrong.
 *
 * @internal
 */
final class ComponentScanner
{
    private const MAX_INCLUDE_DEPTH = 5;

    public function __construct(
        private readonly Filesystem $files,
        private readonly FileViewFinder $finder,
    ) {}

    /**
     * Components that declare at least one checkable option, by tag name
     * without the `x-` (e.g. "button", "forms.input", "ui::badge").
     *
     * @param  bool  $all  Also every other component that uses @attributes, with
     *                     the options that could be read (none for a fresh one).
     * @param  list<string>|null  $only  Limit source reads to these tags.
     * @return array<string, array{file: string, options: array<string, list<string>>, targets?: list<string>}>
     */
    public function components(bool $all = false, bool $includePlain = false, ?array $only = null): array
    {
        $components = [];

        foreach (BladeComponentPaths::directories($this->finder) as [$directory, $prefix]) {
            foreach ($this->files->allFiles($directory) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $tags = BladeComponentPaths::tags($file->getRelativePathname(), $prefix);

                if ($only !== null) {
                    $tags = array_intersect($tags, $only);

                    if ($tags === []) {
                        continue;
                    }
                }

                $component = $this->component($file->getPathname());

                if ($component === null && ($includePlain || ($all && $this->usesMalevich($file->getPathname())))) {
                    $component = ['file' => $file->getPathname(), 'options' => []];
                }

                if ($component === null) {
                    continue;
                }

                foreach ($tags as $tag) {
                    $components[$tag] ??= $component;
                }
            }
        }

        ksort($components);

        return $components;
    }

    /**
     * What one component file declares, or null when it has nothing to check.
     *
     * @return array{file: string, options: array<string, list<string>>, targets: list<string>}|null
     */
    public function component(string $path): ?array
    {
        $declarations = new Declarations;

        try {
            $this->read($path, $declarations, 0);
        } catch (InvalidArgumentException) {
            return null; // Something every option depends on is unknown.
        }

        $options = $declarations->options();

        return $options === [] ? null : [
            'file' => $path,
            'options' => $options,
            'targets' => array_values(array_unique([Malevich::defaultTarget(), ...$declarations->targets])),
        ];
    }

    private function source(string $path): string
    {
        $source = Malevich::prepareBladeSource($this->files->get($path));

        return (string) preg_replace('/@verbatim.*?@endverbatim|\{\{--.*?--\}\}/s', '', $source);
    }

    /**
     * Whether the file prints an element with @attributes (outside comments).
     */
    private function usesMalevich(string $path): bool
    {
        $template = $this->source($path);

        return (bool) preg_match('/(?<!@)@'.preg_quote(Malevich::directive('attributes'), '/').'\b/', $template);
    }

    /**
     * @throws InvalidArgumentException When the component can't be read reliably.
     */
    private function read(string $path, Declarations $declarations, int $depth): void
    {
        $template = $this->source($path);

        $options = Malevich::options();
        $option = Malevich::directive('option');
        $compound = Malevich::directive('compound');
        $cases = Malevich::directive('cases');
        $base = Malevich::directive('base');
        $names = [$option, $compound, $cases, $base, 'include', 'includeIf', 'includeWhen', 'includeUnless', 'includeFirst', 'each', ...$options];
        $pattern = '/(?<!@)@(?<name>'.implode('|', array_map(fn (string $name) => preg_quote($name, '/'), $names)).')\b\s*(?<arguments>'.TagScanner::PARENS.')?/';

        preg_match_all($pattern, $template, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as $match) {
            $name = (string) $match['name'];

            // Without parentheses it is not a declaration (e.g. Tailwind's `@variant dark`).
            if ($match['arguments'] === null) {
                continue;
            }

            $arguments = substr($match['arguments'], 1, -1);

            match (true) {
                $name === 'include' => $this->include($arguments, $declarations, $depth),
                // A partial that may or may not be there could declare anything.
                str_starts_with($name, 'include'), $name === 'each' => throw new InvalidArgumentException('Conditional partial.'),
                $name === $option => $this->option(null, $arguments, $declarations),
                $name === $compound => $this->compound($arguments, $declarations),
                $name === $cases => $this->cases($arguments, $declarations),
                $name === $base => $this->target(ConstantExpression::split($arguments), $declarations),
                default => $this->option($name, $arguments, $declarations),
            };
        }
    }

    /**
     * `@variant([...])`, `@size('icon', [...])`, `@option('padding', [...])`.
     */
    private function option(?string $option, string $arguments, Declarations $declarations): void
    {
        $arguments = ConstantExpression::split($arguments);

        // `@option($name, ...)`: any option might be meant.
        $option ??= self::string(array_shift($arguments));
        $this->target($arguments, $declarations);

        try {
            $map = ConstantExpression::evaluate((string) end($arguments));
        } catch (InvalidArgumentException) {
            $declarations->unchecked($option); // `@size($sizes)`

            return;
        }

        // A string instead of a map styles every value alike: any value is fine.
        is_array($map) ? $declarations->values($option, array_keys($map)) : $declarations->unchecked($option);
    }

    /**
     * `@cases('variant', ['teal' => [...], 'dark' => [...]])`.
     */
    private function cases(string $arguments, Declarations $declarations): void
    {
        $arguments = ConstantExpression::split($arguments);
        $option = self::string($arguments[0] ?? null);

        try {
            $cases = ConstantExpression::entries($arguments[1] ?? '');
        } catch (InvalidArgumentException) {
            $declarations->unchecked($option);

            return;
        }

        $declarations->values($option, array_keys($cases));

        if (isset($arguments[2])) {
            $conditions = ConstantExpression::evaluate((string) preg_replace('/^when\s*:\s*/', '', $arguments[2]));

            if (! is_array($conditions)) {
                throw new InvalidArgumentException('Unexpected @cases when conditions.');
            }

            foreach ($conditions as $condition => $expected) {
                $declarations->values((string) $condition, is_array($expected) ? array_values($expected) : [$expected]);
            }
        }

        foreach ($cases as $source) {
            try {
                $targets = ConstantExpression::entries($source);

                if (self::hasTargetClasses($targets)) {
                    $declarations->targets = [...$declarations->targets, ...self::targetNames(array_keys($targets))];
                }
            } catch (InvalidArgumentException) {
                // Classes may be dynamic even when the option values are known.
            }
        }
    }

    /**
     * Boolean class maps belong to the root. A known non-boolean value under
     * a named key identifies a target map; dynamic-only maps remain unknown.
     *
     * @param  array<array-key, string>  $entries
     */
    private static function hasTargetClasses(array $entries): bool
    {
        foreach ($entries as $key => $source) {
            if (is_int($key)) {
                continue;
            }

            try {
                if (! is_bool(ConstantExpression::evaluate($source))) {
                    return true;
                }
            } catch (InvalidArgumentException) {
                try {
                    ConstantExpression::entries($source);

                    return true;
                } catch (InvalidArgumentException) {
                    // The value's type cannot be established without executing it.
                }
            }
        }

        return false;
    }

    /**
     * `@compound(['variant' => 'primary', 'size' => ['sm', 'md']], '...')`:
     * the values it tests are valid values. If they can't be read, no option
     * of the component can be checked safely.
     */
    private function compound(string $arguments, Declarations $declarations): void
    {
        $arguments = ConstantExpression::split($arguments);

        if (count($arguments) === 3) {
            $this->target([$arguments[0], $arguments[2]], $declarations);
        }

        // `@compound([...], targets: ['default' => ..., 'leading,trailing' => ...])`.
        if (count($arguments) === 2 && preg_match('/^targets\s*:\s*(.*)$/s', $arguments[1], $named)) {
            try {
                $declarations->targets = [...$declarations->targets, ...self::targetNames(array_keys(ConstantExpression::entries($named[1])))];
            } catch (InvalidArgumentException) {
                // Dynamic target keys can't justify consuming a namespace.
            }
        }

        $conditions = ConstantExpression::evaluate($arguments[count($arguments) === 3 ? 1 : 0] ?? '');

        if (! is_array($conditions)) {
            throw new InvalidArgumentException('Unexpected @compound arguments.');
        }

        foreach ($conditions as $option => $expected) {
            $declarations->values((string) $option, is_array($expected) ? array_values($expected) : [$expected]);
        }
    }

    /**
     * Element names of target-map keys: `'leading,trailing'` is two of them.
     *
     * @param  list<int|string>  $keys
     * @return list<string>
     */
    private static function targetNames(array $keys): array
    {
        $names = [];

        foreach ($keys as $key) {
            foreach (explode(',', (string) $key) as $name) {
                $names[] = trim($name);
            }
        }

        return $names;
    }

    /**
     * Record a literal target without guessing dynamic declarations.
     *
     * @param  list<string>  $arguments
     */
    private function target(array $arguments, Declarations $declarations): void
    {
        if (count($arguments) !== 2) {
            return;
        }

        try {
            $declarations->targets[] = self::string($arguments[0]);
        } catch (InvalidArgumentException) {
            // An unknown target cannot justify consuming an external namespace.
        }
    }

    /**
     * `@include('components.partials.sizes')`: shared class maps. A partial
     * that can't be named or found makes the whole component unknown.
     */
    private function include(string $arguments, Declarations $declarations, int $depth): void
    {
        $view = self::string(ConstantExpression::split($arguments)[0] ?? null);

        if ($depth >= self::MAX_INCLUDE_DEPTH) {
            throw new InvalidArgumentException('Partials nested too deep.');
        }

        $this->read($this->finder->find($view), $declarations, $depth + 1);
    }

    /**
     * @throws InvalidArgumentException When the source is not a string literal.
     */
    private static function string(?string $source): string
    {
        $value = ConstantExpression::evaluate((string) $source);

        return is_string($value) ? $value : throw new InvalidArgumentException('Not a string.');
    }
}
