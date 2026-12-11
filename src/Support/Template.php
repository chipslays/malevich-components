<?php

declare(strict_types=1);

namespace Malevich\Components\Support;

use Malevich\Malevich;
use Malevich\MalevichManager;
use Malevich\Support\BladeComponentPaths;
use Malevich\Support\TagScanner;

/** @internal */
final class Template
{
    private const MARKER = '/\A(\s*\{\{--) malevich-components(?=\s)/';

    private const OPTIONS = ['variant', 'size', 'color'];

    public static function prepare(string $source): string
    {
        return preg_match(self::MARKER, $source) ? self::adaptDirectives($source) : $source;
    }

    /** @param list<string> $components The copied component and its dependencies. */
    public static function forCopy(string $source, array $components): string
    {
        $source = self::adaptDirectives((string) preg_replace(self::MARKER, '$1', $source));
        $names = array_fill_keys(str_replace('/', '.', $components), true);

        return preg_replace_callback(
            '/(<\/?)x-malevich::([\w.-]+)(?=[\s\/>])/',
            static fn (array $match): string => isset($names[$match[2]]) ? $match[1].BladeComponentPaths::applicationTag($match[2]) : $match[0],
            $source,
        ) ?? $source;
    }

    private static function adaptDirectives(string $template): string
    {
        $names = array_flip(MalevichManager::DIRECTIVES);
        $directives = Malevich::directives();
        $options = Malevich::options();

        if ($directives === MalevichManager::DIRECTIVES && array_diff(self::OPTIONS, $options) === []) {
            return $template;
        }

        return TagScanner::replaceDirectives($template, function (string $source, string $name, string $expression) use ($names, $directives, $options): string {
            if (isset($names[$name])) {
                return '@'.$directives[$names[$name]].$expression;
            }

            if ($name === 'endstyled') {
                return '@end'.$directives['styled'];
            }

            if ($expression !== '' && in_array($name, self::OPTIONS, true) && ! in_array($name, $options, true)) {
                return '@'.$directives['option']."('{$name}', ".substr(ltrim($expression), 1);
            }

            return $source;
        }, function (array $tag) use ($directives): string {
            $found = TagScanner::findDirective($tag['attributes'], 'attributes');

            if ($found === null) {
                return $tag[0];
            }

            return TagScanner::rebuild($tag, substr_replace($tag['attributes'], '@'.$directives['attributes'], $found['offset'], strlen('@attributes')));
        });
    }
}
