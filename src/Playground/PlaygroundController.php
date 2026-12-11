<?php

declare(strict_types=1);

namespace Malevich\Components\Playground;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use JsonException;

/** @internal */
final class PlaygroundController
{
    public static function assetsPath(): string
    {
        return __DIR__.'/../../resources/playground';
    }

    public function __invoke(Request $request): Response
    {
        abort_unless(Playground::enabled(), 404);

        $playground = Playground::make();
        $components = $playground->components();
        $name = $request->query('component');
        $name = is_string($name) && isset($components[$name]) ? $name : (isset($components['malevich::button']) ? 'malevich::button' : array_key_first($components));
        $catalogue = array_keys($components);

        $selected = $name === null ? null : $playground->describe($name, $components[$name]['file'], $components[$name]['options']) + [
            'name' => $name,
            'file' => $this->relativePath($components[$name]['file']),
            'options' => (object) $components[$name]['options'],
        ];

        return response()->view('malevich::playground', [
            'selected' => $selected,
            'components' => $catalogue,
            'settings' => [
                'component' => $selected,
                'names' => $catalogue,
                'endpoint' => route('malevich.playground.preview', absolute: false),
                'token' => $request->session()->token(),
                'assets' => $playground->assets(),
                'origins' => config('malevich.components.playground.asset_origins', []),
                'bridge' => file_get_contents(self::assetsPath().'/canvas.js'),
            ],
        ], headers: [
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'none'; object-src 'none'; form-action 'none'",
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        abort_unless(Playground::enabled(), 404);
        abort_unless($request->isJson(), 415);
        abort_unless(strlen($request->getContent()) <= 65536, 413);

        $token = $request->header('X-CSRF-TOKEN');
        abort_unless(is_string($token) && hash_equals($request->session()->token(), $token), 419);

        try {
            // Read the original JSON to retain empty strings, whitespace and explicit nulls.
            $input = json_decode($request->getContent(), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(422, 'Invalid preview JSON.');
        }

        $data = Validator::make(is_array($input) ? $input : [], [
            'component' => ['required', 'string', 'max:240'],
            'trace' => ['sometimes', 'boolean'],
            'cases' => ['required', 'array', 'list', 'min:1', 'max:8'],
            'cases.*' => ['present', 'array:content,values,attributes,slots'],
            'cases.*.content' => ['sometimes', 'in:example,slots,empty'],
            'cases.*.values' => ['sometimes', 'array', 'max:40'],
            'cases.*.values.*' => ['string', 'max:240'],
            'cases.*.attributes' => ['sometimes', 'array', 'max:40'],
            'cases.*.slots' => ['sometimes', 'array', 'max:16'],
            'cases.*.slots.*' => ['array:text,class,component'],
            'cases.*.slots.*.text' => ['sometimes', 'string', 'max:4000'],
            'cases.*.slots.*.class' => ['sometimes', 'string', 'max:800'],
            'cases.*.slots.*.component' => ['sometimes', 'string', 'max:240'],
        ])->validate();

        $name = $data['component'];
        $names = [$name];
        foreach ($data['cases'] as $state) {
            foreach (($state['slots'] ?? []) as $slot) {
                if (isset($slot['component'])) {
                    $names[] = $slot['component'];
                }
            }
        }

        $playground = Playground::make();
        $components = $playground->components($names);
        abort_unless(isset($components[$name]), 404);

        $selected = $components[$name];
        $description = $playground->describe($name, $selected['file'], $selected['options']);
        $renderer = new PreviewRenderer;
        $results = [];

        foreach ($data['cases'] as $state) {
            foreach (($state['attributes'] ?? []) as $value) {
                abort_if(strlen(serialize($value)) > 4096, 422, 'A prop exceeds the 4 KiB preview limit.');
            }
            $results[] = $renderer->render($name, $components, $state, $description, (bool) ($data['trace'] ?? false));
        }

        return response()->json(['results' => $results], headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function relativePath(string $file): string
    {
        $path = str_replace('\\', '/', $file);
        foreach (array_filter([base_path(), getcwd()]) as $root) {
            $prefix = rtrim(str_replace('\\', '/', $root), '/').'/';

            if (str_starts_with($path, $prefix)) {
                return substr($path, strlen($prefix));
            }
        }

        return basename($path);
    }
}
