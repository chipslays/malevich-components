<?php

declare(strict_types=1);

namespace Malevich\Components\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Malevich\Components\Support\Template;
use Malevich\Support\BladeComponentPaths;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;

use function Laravel\Prompts\multiselect;

#[AsCommand(name: 'malevich:add')]
class AddCommand extends Command
{
    protected $signature = 'malevich:add
        {name?* : Kit component names, e.g. "button"; omit to pick from a list}
        {--force : Overwrite components that already exist}';

    protected $description = 'Copy ready-made kit components into your project';

    /**
     * Kit components that use other kit components, added along with them.
     *
     * @var array<string, list<string>>
     */
    private const DEPENDENCIES = [
        'button/group' => ['button'],
        'input' => ['field'],
    ];

    public function handle(Filesystem $files): int
    {
        $sources = self::sources($files);
        $names = array_values(array_unique((array) $this->argument('name')));

        if ($names === []) {
            if (! $this->input->isInteractive()) {
                $this->components->error('Specify at least one component name.');

                return self::FAILURE;
            }

            $names = multiselect(
                label: 'Which kit components do you want to add?',
                options: array_keys($sources),
                required: true,
                hint: 'Space to select, Enter to confirm.',
            );
        }

        $directory = BladeComponentPaths::applicationPath();

        if ($directory === null) {
            $this->components->error('Set malevich.path to your components directory.');

            return self::FAILURE;
        }

        $directory = rtrim($directory, '/\\');
        $requested = [];
        $status = self::SUCCESS;
        foreach (array_map('strval', $names) as $name) {
            $name = Str::replaceEnd('.blade.php', '', str_replace('\\', '/', $name));

            if (str_contains($name, '..') || ! preg_match('#^[\w-]+(?:[/.][\w-]+)*$#D', $name)) {
                $this->components->error('Invalid component name.');
                $status = self::FAILURE;

                continue;
            }

            $name = str_replace('.', '/', $name);
            $canonical = array_search($name, $sources, true);
            $requested[$canonical === false ? $name : $canonical] = true;
        }

        $bundled = [];
        foreach (array_keys($requested) as $name) {
            if (($sources[$name] ?? null) === $name.'/index') {
                foreach (array_keys($sources) as $child) {
                    if (str_starts_with($child, $name.'/')) {
                        $bundled[$child] = true;
                    }
                }
            }
        }

        $selected = $requested + $bundled;
        $dependencies = [];
        foreach (array_keys($selected) as $name) {
            foreach (self::DEPENDENCIES[$name] ?? [] as $dependency) {
                $dependencies[$dependency] = true;
            }
        }

        $written = false;
        foreach (array_keys($dependencies + $selected) as $name) {
            $name = (string) $name;
            $source = $sources[$name] ?? $name;
            $path = self::destination($files, $directory, $name, $source);

            if (! isset($requested[$name]) && $files->isFile($path) && (! isset($bundled[$name]) || ! $this->option('force'))) {
                continue;
            }

            if (! isset($selected[$name])) {
                $this->components->info("[{$name}] is required by the requested components.");
            }

            foreach (self::DEPENDENCIES[$name] ?? [] as $dependency) {
                if (! $files->isFile(self::destination($files, $directory, $dependency, $sources[$dependency]))) {
                    $this->components->error("Cannot add [{$name}] without its [{$dependency}] component.");
                    $status = self::FAILURE;

                    continue 2;
                }
            }

            if ($this->add($files, $name, $source, $path, array_keys($sources)) !== self::SUCCESS) {
                $status = self::FAILURE;
            } else {
                $written = true;
            }
        }

        if ($written) {
            BladeComponentPaths::registerApplicationDirectory();
        }

        // Kit components use the theme tokens; without them Tailwind skips their colors.
        if ($written && ! $files->exists(resource_path('css/vendor/malevich.css'))) {
            $this->newLine();
            $this->line('  <fg=gray>Next:</> publish the theme tokens the kit uses and import them after Tailwind:');
            $this->line('  <info>php artisan vendor:publish --tag=malevich:theme</info>');
            $this->line("  <info>@import './vendor/malevich.css';</info> <fg=gray>in resources/css/app.css</>");
        }

        return $status;
    }

    /** @param list<string> $available */
    private function add(Filesystem $files, string $name, string $source, string $path, array $available): int
    {
        $source = self::kit().'/'.$source.'.blade.php';

        if (! in_array($name, $available, true) || ! $files->isFile($source)) {
            $this->components->error("Kit component [{$name}] does not exist.");
            $this->line('Available: '.OutputFormatter::escape(implode(', ', $available)));

            return self::FAILURE;
        }

        if ($files->isDirectory($path)) {
            $this->components->error('A directory already exists at the component path.');

            return self::FAILURE;
        }

        $exists = $files->exists($path);

        if ($exists && ! $this->option('force')) {
            $this->components->error('Component already exists.');
            $this->line('Run again with <comment>--force</comment> to overwrite it.');

            return self::FAILURE;
        }

        $files->ensureDirectoryExists(dirname($path));

        $contents = Template::forCopy($files->get($source), [$name, ...(self::DEPENDENCIES[$name] ?? [])]);

        if ($files->put($path, $contents, lock: true) !== strlen($contents)) {
            $this->components->error('Could not copy the kit component.');

            return self::FAILURE;
        }

        $this->components->info($exists ? 'Kit component overwritten.' : 'Kit component added.');
        $this->components->twoColumnDetail('File', OutputFormatter::escape($path));
        $this->components->twoColumnDetail('Tag', OutputFormatter::escape('<'.BladeComponentPaths::applicationTag($name).'>'));

        return self::SUCCESS;
    }

    private static function kit(): string
    {
        return dirname(__DIR__, 3).'/resources/views/components';
    }

    /**
     * Component names mapped to their kit file paths without the Blade extension.
     *
     * @return array<string, string>
     */
    private static function sources(Filesystem $files): array
    {
        $sources = [];

        foreach ($files->allFiles(self::kit()) as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php') && $file->getRelativePathname() !== 'primitive.blade.php') {
                $source = substr(str_replace('\\', '/', $file->getRelativePathname()), 0, -10);
                $sources[Str::replaceEnd('/index', '', $source)] = $source;
            }
        }

        ksort($sources);

        return $sources;
    }

    private static function destination(Filesystem $files, string $directory, string $name, string $source): string
    {
        $path = $directory.'/'.$source.'.blade.php';

        if ($source === $name) {
            return $path;
        }

        // Follow Blade's lookup order so installs and updates use the effective copy.
        $flat = $directory.'/'.$name.'.blade.php';

        if ($files->exists($flat)) {
            return $flat;
        }

        $repeated = $directory.'/'.$name.'/'.basename($name).'.blade.php';

        return ! $files->exists($path) && $files->isFile($repeated) ? $repeated : $path;
    }
}
