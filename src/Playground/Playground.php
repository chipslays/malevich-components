<?php

declare(strict_types=1);

namespace Malevich\Components\Playground;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\FileViewFinder;
use InvalidArgumentException;
use LogicException;
use Malevich\Components\Support\ComponentScanner;
use Malevich\Malevich;
use Malevich\Support\ConstantExpression;
use Malevich\Support\TagScanner;
use Throwable;

/** @internal */
final class Playground
{
    private function __construct(
        private readonly ComponentScanner $scanner,
        private readonly Filesystem $files,
    ) {}

    public static function make(): self
    {
        $finder = app('view')->getFinder();

        if (! $finder instanceof FileViewFinder) {
            throw new LogicException('The Malevich playground needs Laravel’s file view finder.');
        }

        return new self(new ComponentScanner(new Filesystem, $finder), new Filesystem);
    }

    public static function enabled(): bool
    {
        return app()->isLocal() && filter_var(config('malevich.components.playground.enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function routes(): void
    {
        $path = trim((string) config('malevich.components.playground.path', 'malevich'), '/');
        $middleware = array_unique(['web', ...(array) config('malevich.components.playground.middleware', [])]);

        Route::middleware($middleware)->group(function () use ($path) {
            Route::get($path, PlaygroundController::class)->name('malevich.playground');
            Route::post($path.'/preview', [PlaygroundController::class, 'preview'])->name('malevich.playground.preview');
        });
    }

    /**
     * @param  list<string>|null  $only
     * @return array<string, array{file: string, options: array<string, list<string>>}>
     */
    public function components(?array $only = null): array
    {
        $names = $only === null ? null : array_values(array_unique([...$only, ...array_map(fn (string $name) => Str::beforeLast($name, '.'), $only)]));
        $discovered = $this->scanner->components(all: true, includePlain: (bool) config('malevich.components.playground.include_plain', false), only: $names);
        $order = array_flip(Malevich::options());
        $components = [];

        foreach ($discovered as $name => $component) {
            $parent = Str::beforeLast($name, '.');

            if ($name === 'malevich::primitive'
                || ! preg_match('/^[a-zA-Z0-9][\w.-]*(?:::[a-zA-Z0-9][\w.-]*)?$/D', $name)
                || ($only !== null && ! in_array($name, $only, true))
                || ($parent !== $name && ($discovered[$parent]['file'] ?? null) === $component['file'])) {
                continue;
            }

            $options = array_filter($component['options'], PreviewRenderer::validAttribute(...), ARRAY_FILTER_USE_KEY);
            uksort($options, fn (string $a, string $b) => [$order[$a] ?? PHP_INT_MAX, $a] <=> [$order[$b] ?? PHP_INT_MAX, $b]);
            $components[$name] = ['file' => $component['file'], 'options' => $options];
        }

        return $components;
    }

    /**
     * @param  array<string, list<string>>  $options
     * @return array{tag: string, body: string, hasExample: bool, slots: array<string, array{text: string, class: string}>, props: array<string, array{type: string, value: mixed, required: bool}>, defaults: array<string, string>, exampleValues: array<string, string>}
     */
    public function describe(string $name, string $file, array $options): array
    {
        $source = $this->files->get($file);
        $body = Str::headline(Str::afterLast(Str::afterLast($name, '::'), '.'));
        $tag = "<x-{$name}>{$body}</x-{$name}>";
        $hasExample = false;
        $exampleValues = [];

        if (preg_match('/^\s*\{\{--(.*?)--\}\}/s', $source, $comment)) {
            $pattern = '/<x-'.preg_quote($name, '/').'(?=[\s\/>])(?<attrs>(?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(?:\/>|>(?<body>.*?)<\/x-'.preg_quote($name, '/').'\s*>)/s';

            if (preg_match($pattern, $comment[1], $example)) {
                $tag = $example[0];
                $body = trim($example['body'] ?? '');
                $hasExample = true;
                $exampleValues = array_intersect_key(TagScanner::staticAttributes($example['attrs']), $options);
            }
        }

        $slots = [];
        $rest = preg_replace_callback(
            '/<x-slot(?::([a-zA-Z][\w-]*)|\s+name=["\']([a-zA-Z][\w-]*)["\'])([^>]*)>(.*?)<\/x-slot(?::[\w-]+)?\s*>/s',
            function (array $match) use (&$slots): string {
                preg_match('/(?:^|\s)class=["\']([^"\']*)["\']/', $match[3], $class);
                $slots[$match[1] ?: $match[2]] = ['text' => trim($match[4]), 'class' => $class[1] ?? ''];

                return '';
            },
            $body,
        ) ?? $body;

        $props = $this->props($source);
        $defaults = [];
        foreach (array_intersect_key($props, $options) as $key => $prop) {
            $value = $prop['value'];

            if (is_scalar($value)) {
                $defaults[$key] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
            }
        }

        return [
            'tag' => $tag,
            'body' => $body,
            'hasExample' => $hasExample,
            'slots' => ['default' => ['text' => trim($rest), 'class' => '']] + $slots,
            'props' => array_diff_key($props, $options),
            'defaults' => $defaults,
            'exampleValues' => $exampleValues,
        ];
    }

    /**
     * @return array<string, array{type: string, value: mixed, required: bool}>
     */
    private function props(string $source): array
    {
        $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);

        if (! preg_match('/(?<!@)@props\s*(?<arguments>'.TagScanner::PARENS.')/', $source, $match)) {
            return [];
        }

        try {
            $entries = ConstantExpression::entries(substr($match['arguments'], 1, -1));
        } catch (InvalidArgumentException) {
            return [];
        }

        $props = [];
        foreach ($entries as $key => $expression) {
            $required = is_int($key);

            try {
                $value = ConstantExpression::evaluate($expression);
            } catch (InvalidArgumentException) {
                $value = null;
            }

            $name = $required ? $value : $key;

            if (! is_string($name) || ! PreviewRenderer::validAttribute($name)) {
                continue;
            }

            $props[$name] = [
                'type' => match (true) {
                    is_bool($value) => 'boolean',
                    is_int($value), is_float($value) => 'number',
                    is_array($value) => 'json',
                    $value === null && trim($expression) === 'null' => 'null',
                    default => 'text',
                },
                'value' => $required ? null : $value,
                'required' => $required,
            ];
        }

        return $props;
    }

    /** @return array{head: string, scripts: bool, issue: ?string} */
    public function assets(): array
    {
        $scripts = (bool) config('malevich.components.playground.scripts', false);

        try {
            $head = config('malevich.components.playground.head');

            if (is_string($head)) {
                return ['head' => Blade::render($head, deleteCachedView: true), 'scripts' => $scripts, 'issue' => null];
            }

            $entries = config('malevich.components.playground.vite_entries');
            $entries = is_array($entries) ? $entries : self::viteEntries(base_path());

            if ($entries !== [] && (is_file(public_path('hot')) || is_file(public_path('build/manifest.json')))) {
                return ['head' => (string) app(Vite::class)($entries), 'scripts' => $scripts, 'issue' => null];
            }
        } catch (Throwable $e) {
            return ['head' => '', 'scripts' => $scripts, 'issue' => 'Preview assets: '.$e->getMessage()];
        }

        return ['head' => '', 'scripts' => $scripts, 'issue' => 'Preview assets are missing. Start Vite, build the assets, or set playground.head.'];
    }

    /** @return list<string> */
    public static function viteEntries(string $base): array
    {
        $entries = [];
        foreach (['js', 'ts', 'mjs', 'mts', 'cjs'] as $extension) {
            $config = "{$base}/vite.config.{$extension}";

            if (is_file($config) && preg_match('/\binput\s*:\s*(\[[^\]]*\]|\'[^\']*\'|"[^"]*")/', (string) file_get_contents($config), $input)) {
                preg_match_all('/[\'"]([^\'"]+)[\'"]/', $input[1], $strings);
                $entries = $strings[1];

                break;
            }
        }

        $entries = $entries === [] ? ['resources/css/app.css', 'resources/js/app.js'] : $entries;

        return array_values(array_filter($entries, fn (string $entry) => is_file("{$base}/{$entry}")));
    }
}
