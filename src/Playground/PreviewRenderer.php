<?php

declare(strict_types=1);

namespace Malevich\Components\Playground;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Malevich\Malevich;
use Malevich\MalevichManager;
use Throwable;

/** @internal */
final class PreviewRenderer
{
    /** @var list<mixed> */
    private array $bindings = [];

    public static function validAttribute(string $name): bool
    {
        return strlen($name) <= 64
            && preg_match('/^[a-zA-Z][a-zA-Z0-9_.:-]*$/D', $name) === 1
            && ! in_array(strtolower($name), ['attributes', 'slot'], true)
            && ! str_starts_with(strtolower($name), 'bind:');
    }

    /**
     * @param  array<string, array{file: string, options: array<string, list<string>>}>  $catalogue
     * @param  array<string, mixed>  $state
     * @param  array{tag: string, body: string}  $example
     * @return array{tag: string, html: ?string, error: ?string, ms: float, bytes: int, warnings: list<string>}
     */
    public function render(string $name, array $catalogue, array $state, array $example, bool $trace): array
    {
        $this->bindings = [];
        $start = hrtime(true);
        $warnings = [];
        $options = $catalogue[$name]['options'];

        $attributes = [];
        foreach (($state['values'] ?? []) as $key => $value) {
            if (in_array($value, $options[$key] ?? [], true)) {
                $attributes[$key] = match ($value) {
                    'true' => true,
                    'false' => false,
                    default => $value,
                };
            } else {
                $warnings[] = "Unknown option value for {$key}.";
            }
        }

        foreach (($state['attributes'] ?? []) as $key => $value) {
            if (self::validAttribute((string) $key) && ! isset($options[$key])) {
                $attributes[$key] = $value;
            } else {
                $warnings[] = "Ignored attribute {$key}.";
            }
        }

        [$template, $tag] = match ($state['content'] ?? 'example') {
            'slots' => $this->slots($name, $attributes, $state['slots'] ?? [], $catalogue, $warnings),
            'empty' => $this->tags($name, $attributes, '', ''),
            default => $this->tags($name, $attributes, $example['body'], $example['body']),
        };

        // Preserve the author’s complete example, including bound props, when using it as-is.
        if (($state['content'] ?? 'example') === 'example' && $attributes === []) {
            $tag = $template = $example['tag'];
        } elseif (($state['content'] ?? 'example') === 'example') {
            // Keep the example's own arguments unless the controls supply the same attribute.
            $tag = $this->mergeExample($example['tag'], $tag, array_keys($attributes));
            $template = $this->mergeExample($example['tag'], $template, array_keys($attributes));
        }

        $manager = app(MalevichManager::class);
        $previewManager = $trace === $manager->isDebugging() ? null : clone $manager;
        $html = $error = null;
        $directory = (string) config('view.compiled');
        $file = rtrim($directory, '/\\').'/malevich-preview-'.Str::uuid().'.blade.php';
        $compiled = Blade::getCompiledPath($file);

        try {
            if ($previewManager !== null) {
                $previewManager->debug($trace);
                Malevich::swap($previewManager);
            }
            File::ensureDirectoryExists($directory);
            File::put($file, $template);
            $html = trim(view()->file($file, ['__preview' => $this->bindings])->render());

            if (strlen($html) > 262144) {
                $html = null;
                $error = 'Rendered HTML exceeds the 256 KiB preview limit.';
            }
        } catch (Throwable $e) {
            while ($e->getPrevious() !== null) {
                $e = $e->getPrevious();
            }

            $error = mb_scrub(mb_substr($e->getMessage(), 0, 4000));
        } finally {
            if ($previewManager !== null) {
                Malevich::swap($manager);
            }
            File::delete([$file, $compiled]);
        }

        $html = $html === null ? null : mb_scrub($html);

        return ['tag' => $tag, 'html' => $html, 'error' => $error, 'ms' => round((hrtime(true) - $start) / 1e6, 2), 'bytes' => strlen($html ?? ''), 'warnings' => $warnings];
    }

    /**
     * Retain the original opening-tag syntax. Tokenize the attribute list so
     * a quoted value containing whitespace or ">" stays with its attribute.
     *
     * @param  list<string>  $overrides
     */
    private function mergeExample(string $example, string $generated, array $overrides): string
    {
        $opening = '/^<x-[\w:.-]+(?<attributes>(?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(?:\/?>)/s';

        if (! preg_match($opening, $example, $match) || ! preg_match($opening, $generated, $target, PREG_OFFSET_CAPTURE)) {
            return $generated;
        }

        $rest = (string) preg_replace_callback(
            '/\s+(?<name>[\w:.-]+)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?/',
            static fn (array $attribute): string => in_array(preg_replace('/^(?:bind:|:)/', '', $attribute['name']), $overrides, true) ? '' : $attribute[0],
            $match['attributes'],
        );

        return substr_replace($generated, $rest, $target['attributes'][1] + strlen($target['attributes'][0]), 0);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, array{text?: string, class?: string, component?: string}>  $slots
     * @param  array<string, array{file: string, options: array<string, list<string>>}>  $catalogue
     * @param  list<string>  $warnings
     * @return array{string, string}
     */
    private function slots(string $name, array $attributes, array $slots, array $catalogue, array &$warnings): array
    {
        $template = $display = [];
        foreach ($slots as $slot => $input) {
            if (! preg_match('/^[a-zA-Z][\w-]{0,63}$/D', $slot)) {
                $warnings[] = "Ignored slot {$slot}.";

                continue;
            }

            $text = $input['text'] ?? '';
            $child = $input['component'] ?? '';
            $class = $input['class'] ?? '';
            $source = $text === '' ? '' : '{{ '.$this->bind($text).' }}';
            $literal = str_replace(['{', '@'], ['&#123;', '&#64;'], e($text));

            if ($child !== '') {
                if ($child === $name || ! isset($catalogue[$child])) {
                    $warnings[] = "Nested component {$child} is unavailable.";
                } else {
                    $source .= "<x-{$child} />";
                    $literal .= "<x-{$child} />";
                }
            }

            if ($slot !== 'default') {
                $source = "<x-slot:{$slot}".($class === '' ? '' : ' :class="'.$this->bind($class).'"').">{$source}</x-slot:{$slot}>";
                $literal = "<x-slot:{$slot}".($class === '' ? '' : $this->attribute('class', $class)).">{$literal}</x-slot:{$slot}>";
            }

            $template[] = $source;
            $display[] = $literal;
        }

        return $this->tags($name, $attributes, implode("\n", $template), implode("\n", $display));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{string, string}
     */
    private function tags(string $name, array $attributes, string $template, string $display): array
    {
        $opening = $literal = "<x-{$name}";
        foreach ($attributes as $key => $value) {
            $opening .= ' :'.$key.'="'.$this->bind($value).'"';
            $literal .= $this->attribute($key, $value);
        }

        return [
            trim($template) === '' ? $opening.' />' : $opening.'>'.$template."</x-{$name}>",
            trim($display) === '' ? $literal.' />' : $literal.'>'.$display."</x-{$name}>",
        ];
    }

    private function bind(mixed $value): string
    {
        $key = count($this->bindings);
        $this->bindings[] = $value;

        return '$__preview['.$key.']';
    }

    private function attribute(string $key, mixed $value): string
    {
        if ($value === true) {
            return ' '.$key;
        }

        if (is_string($value) && $value !== '' && ! preg_match('/["<>&{@\\\\\x00-\x1f]/', $value)) {
            return ' '.$key.'="'.$value.'"';
        }

        $expression = match (true) {
            is_string($value) && $value === '' => "''",
            is_string($value) => "base64_decode('".base64_encode($value)."')",
            is_array($value) => "json_decode(base64_decode('".base64_encode((string) json_encode($value))."'), true)",
            default => var_export($value, true),
        };

        return ' :'.$key.'="'.$expression.'"';
    }
}
