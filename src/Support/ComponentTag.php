<?php

declare(strict_types=1);

namespace Malevich\Components\Support;

/** @internal */
final class ComponentTag
{
    public static function forApplication(string $name): string
    {
        $prefix = config('malevich.components.prefix');

        return 'x-'.($prefix ? $prefix.'::' : '').str_replace(['/', '\\'], '.', $name);
    }
}
