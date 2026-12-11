<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$configuredPath = getenv('MALEVICH_CORE_PATH');
$path = realpath($configuredPath !== false && $configuredPath !== '' ? $configuredPath : $root.'/../malevich');

if ($path === false || ! is_file($path.'/composer.json')) {
    fwrite(STDERR, "Malevich core checkout not found. Set MALEVICH_CORE_PATH to its directory.\n");
    exit(1);
}

$package = json_decode((string) file_get_contents($path.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

if (($package['name'] ?? null) !== 'malevich/malevich') {
    fwrite(STDERR, "MALEVICH_CORE_PATH must point to a malevich/malevich checkout.\n");
    exit(1);
}

$manifest = json_decode((string) file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$constraint = $manifest['require']['malevich/malevich'];

if (! preg_match('/^\^(\d+\.\d+)(?:\.(\d+))?$/D', $constraint, $version)) {
    fwrite(STDERR, "Expected a caret constraint for the core dependency in composer.json.\n");
    exit(1);
}

$manifest['require']['malevich/malevich'] .= '@dev';
$path = str_replace('\\', '/', $path);
$manifest['repositories'] = [
    [
        'type' => 'path',
        'url' => $path,
        'options' => [
            'symlink' => true,
            'reference' => 'config',
            // Include the path in Composer's reference so it replaces a moved link.
            'source-path' => $path,
            'versions' => ['malevich/malevich' => $version[1].'.x-dev'],
        ],
    ],
    ...($manifest['repositories'] ?? []),
];

$contents = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;

if (file_put_contents($root.'/composer.local.json', $contents, LOCK_EX) !== strlen($contents)) {
    fwrite(STDERR, "Could not write composer.local.json.\n");
    exit(1);
}
