<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $selected ? $selected['name'].' · ' : '' }}Malevich Playground</title>
    <style>{!! file_get_contents(\Malevich\Components\Playground\PlaygroundController::assetsPath().'/studio.css') !!}</style>
</head>
<body>
@include('malevich::playground-icons')
<a class="skip" href="#workspace">Skip to workspace</a>
<div class="studio" id="studio" data-mobile="canvas">
    <header class="topbar">
        <a class="brand" href="{{ route('malevich.playground', absolute: false) }}" aria-label="Malevich Playground">
            <span class="mark" aria-hidden="true"></span>
            <span class="brand-name">Malevich</span>
            <span class="brand-divider" aria-hidden="true"></span>
            <span class="brand-page">Playground</span>
        </a>
        <div class="top-actions">
            <label class="sr-only" for="ui-theme">Workspace theme</label>
            <select id="ui-theme" class="quiet" title="Workspace theme">
                <option value="system">System</option>
                <option value="light">Light</option>
                <option value="dark">Dark</option>
            </select>
            @if ($selected)
                <button id="focus-mode" class="quiet icon-button" type="button" aria-label="Focus mode" title="Focus mode" aria-pressed="false">
                    <svg class="icon" aria-hidden="true"><use href="#pg-maximize"/></svg>
                </button>
                <button id="copy-top" class="primary" type="button" aria-label="Copy Blade" title="Copy Blade" disabled>
                    <svg class="icon" aria-hidden="true"><use href="#pg-copy"/></svg><span>Copy Blade</span>
                </button>
            @endif
        </div>
    </header>

    <nav class="mobile-nav" aria-label="Workspace panels">
        <button type="button" data-mobile-panel="catalogue" aria-pressed="false">Components</button>
        <button type="button" data-mobile-panel="canvas" aria-pressed="true">Workspace</button>
        @if ($selected)
            <button type="button" data-mobile-panel="editor" aria-pressed="false">Controls</button>
        @endif
    </nav>

    <aside class="catalogue" aria-label="Component catalogue">
        <div class="catalogue-head">
            <h2>Components</h2>
            <label class="search">
                <svg class="icon" aria-hidden="true"><use href="#pg-search"/></svg>
                <input id="component-search" type="search" placeholder="Search" aria-label="Find a component" autocomplete="off">
                <kbd aria-hidden="true">/</kbd>
            </label>
        </div>
        <nav class="component-list" aria-label="Components">
            <section id="favorites-group" hidden>
                <h3>Favorites</h3>
                <div id="favorites-list"></div>
            </section>
            @php
                $groups = [];
                foreach ($components as $key) {
                    $parts = explode('::', $key, 2);
                    $groups[count($parts) === 2 ? $parts[0] : 'Application'][] = $key;
                }
            @endphp
            @foreach ($groups as $group => $entries)
                <section data-component-group>
                    <h3>{{ $group }}</h3>
                    @foreach ($entries as $key)
                        <a class="component-link" data-component="{{ $key }}" href="{{ route('malevich.playground', ['component' => $key], false) }}" @if ($selected && $selected['name'] === $key) aria-current="page" @endif>
                            {{ \Illuminate\Support\Str::after($key, '::') }}
                        </a>
                    @endforeach
                </section>
            @endforeach
            <p class="catalogue-empty" id="search-empty" hidden>No matching components.</p>
        </nav>
    </aside>

    <main id="workspace" class="workspace" tabindex="-1">
        @if ($selected)
            <header class="component-header">
                <div class="heading-line">
                    <h1>{{ \Illuminate\Support\Str::headline(str_replace('.', ' ', \Illuminate\Support\Str::after($selected['name'], '::'))) }}</h1>
                    <button class="favorite icon-button" id="favorite" type="button" aria-label="Favorite component" title="Favorite component" aria-pressed="false">
                        <svg class="icon" aria-hidden="true"><use href="#pg-star"/></svg>
                    </button>
                </div>
                <div class="component-meta">
                    <code>&lt;x-{{ $selected['name'] }}&gt;</code>
                    <span class="component-file" title="{{ $selected['file'] }}"><svg class="icon" aria-hidden="true"><use href="#pg-file"/></svg>{{ $selected['file'] }}</span>
                </div>
            </header>

            <div class="workspace-tabs" role="tablist" aria-label="Workspace view" data-tabs>
                <button id="preview-tab" role="tab" type="button" aria-selected="true" aria-controls="preview-panel">Preview</button>
                <button id="variants-tab" role="tab" type="button" aria-selected="false" aria-controls="variants-panel" tabindex="-1">Variants</button>
            </div>

            <section id="preview-panel" role="tabpanel" aria-labelledby="preview-tab" class="view-panel">
                <div class="preview-surface">
                    <section class="canvas-card" aria-label="Interactive preview">
                        <div class="canvas-tools">
                            <div class="tool-group viewport-group">
                                <label class="viewport-control">
                                    <svg class="icon" aria-hidden="true"><use href="#pg-monitor"/></svg>
                                    <span class="sr-only">Viewport width</span>
                                    <select id="viewport" title="Viewport width">
                                        <option value="0">Fit available</option>
                                        <option value="375">Phone · 375</option>
                                        <option value="768">Tablet · 768</option>
                                        <option value="1024">Desktop · 1024</option>
                                        <option value="custom">Custom width</option>
                                    </select>
                                </label>
                                <label class="sr-only" for="viewport-custom">Custom width in pixels</label>
                                <input id="viewport-custom" type="number" min="240" max="1920" value="640" step="1" hidden>
                            </div>
                            <div class="tool-group canvas-actions">
                                <details class="canvas-settings" id="canvas-settings">
                                    <summary class="icon-button" title="Canvas settings">
                                        <svg class="icon" aria-hidden="true"><use href="#pg-sliders"/></svg><span class="sr-only">Canvas settings</span>
                                    </summary>
                                    <div class="settings-panel">
                                        <label class="field" for="preview-theme">
                                            <span class="field-label">Theme</span>
                                            <select id="preview-theme">
                                                <option value="light">Light</option>
                                                <option value="dark">Dark</option>
                                                <option value="system">System</option>
                                            </select>
                                        </label>
                                        <label class="field" for="surface">
                                            <span class="field-label">Background</span>
                                            <select id="surface">
                                                <option value="dots">Grid</option>
                                                <option value="plain">Plain</option>
                                            </select>
                                        </label>
                                        <label class="field" for="layout">
                                            <span class="field-label">Placement</span>
                                            <select id="layout">
                                                <option value="center">Centered</option>
                                                <option value="flow">Page layout</option>
                                            </select>
                                        </label>
                                    </div>
                                </details>
                                <button id="inspect" class="quiet" type="button" aria-pressed="false" title="Pick an element in the preview">
                                    <svg class="icon" aria-hidden="true"><use href="#pg-pointer"/></svg><span class="action-label" id="inspect-label">Pick element</span>
                                </button>
                                <button id="rerender" class="quiet" type="button" title="Render again (Shift + R)">
                                    <svg class="icon" aria-hidden="true"><use href="#pg-rotate"/></svg><span class="action-label">Render</span>
                                </button>
                            </div>
                        </div>
                        <div id="canvas-scroll" class="canvas-scroll">
                            <div id="canvas-holder" class="canvas-holder">
                                <iframe id="preview-frame" title="Component preview" sandbox="allow-scripts" referrerpolicy="no-referrer" hidden></iframe>
                                <div id="canvas-message" class="canvas-message" role="status">Rendering example…</div>
                            </div>
                        </div>
                        <footer class="canvas-footer">
                            <span id="render-status" class="render-status" role="status" data-state="working">Rendering…</span>
                            <span id="viewport-size" class="metrics"></span>
                            <span id="render-metrics" class="metrics"></span>
                        </footer>
                    </section>
                    <section class="dock" aria-label="Developer tools">
                        <div class="dock-header">
                            <div role="tablist" aria-label="Developer tools" data-tabs>
                                <button id="blade-tab" role="tab" type="button" aria-selected="true" aria-controls="blade-panel">Blade</button>
                                <button id="html-tab" role="tab" type="button" aria-selected="false" aria-controls="html-panel" tabindex="-1">HTML</button>
                                <button id="element-tab" role="tab" type="button" aria-selected="false" aria-controls="element-panel" tabindex="-1">Element</button>
                                <button id="console-tab" role="tab" type="button" aria-selected="false" aria-controls="console-panel" tabindex="-1">Console <span class="tab-count" id="console-count" hidden></span></button>
                            </div>
                            <div class="dock-actions">
                                <label id="trace-control" class="toggle" hidden><input type="checkbox" id="trace"> Class trace</label>
                                <button id="clear-console" class="quiet" type="button" hidden>Clear</button>
                                <button id="copy-dock" class="quiet icon-button" type="button" aria-label="Copy panel contents" title="Copy panel contents" disabled>
                                    <svg class="icon" aria-hidden="true"><use href="#pg-copy"/></svg>
                                </button>
                            </div>
                        </div>
                        <div role="tabpanel" id="blade-panel" aria-labelledby="blade-tab"><pre tabindex="0"><code id="blade-code">{{ $selected['tag'] }}</code></pre></div>
                        <div role="tabpanel" id="html-panel" aria-labelledby="html-tab" hidden><pre tabindex="0"><code id="html-code">Render a component to see its HTML.</code></pre></div>
                        <div role="tabpanel" id="element-panel" aria-labelledby="element-tab" hidden><div id="element-result" class="dock-empty">Choose “Pick element” and click a node in the preview.</div></div>
                        <div role="tabpanel" id="console-panel" aria-labelledby="console-tab" hidden><div id="console-result" class="dock-empty">Browser logs, blocked actions and render errors appear here.</div></div>
                    </section>
                </div>
                <div class="asset-warning" id="asset-warning" hidden></div>
            </section>

            <section id="variants-panel" role="tabpanel" aria-labelledby="variants-tab" class="view-panel" hidden>
                <div id="variant-controls" class="variant-controls"></div>
                <div id="variant-status" class="variant-status" role="status"></div>
                <div id="variant-grid" class="variant-grid"></div>
                <div id="variant-pages" class="variant-pages" hidden>
                    <button id="variant-prev" type="button">Previous</button>
                    <span id="variant-page-label"></span>
                    <button id="variant-next" type="button">Next</button>
                </div>
            </section>
        @else
            <div class="empty-state"><h1>No components found</h1><p>Create a Malevich component with <code>php artisan make:malevich button</code> and reload this page.</p></div>
        @endif
    </main>

    @if ($selected)
        <aside class="editor" aria-label="Component controls">
            <div class="editor-head">
                <div class="section-title">
                    <h2>Controls</h2>
                    <button id="reset" class="quiet icon-button" type="button" aria-label="Reset controls" title="Reset controls"><svg class="icon" aria-hidden="true"><use href="#pg-rotate"/></svg></button>
                </div>
                <div class="preset-row">
                    <label class="sr-only" for="presets">Saved presets</label>
                    <select id="presets"><option value="">Saved presets</option></select>
                    <button type="button" id="save-preset">Save preset</button>
                    <button type="button" id="delete-preset" hidden>Delete</button>
                </div>
            </div>
            <div class="editor-tabs" role="tablist" aria-label="Control panels" data-tabs>
                <button id="options-tab" role="tab" type="button" aria-controls="options-panel" aria-selected="true">Options</button>
                <button id="props-tab" role="tab" type="button" aria-controls="props-panel" aria-selected="false" tabindex="-1">Props</button>
                <button id="content-tab" role="tab" type="button" aria-controls="content-panel" aria-selected="false" tabindex="-1">Content</button>
            </div>
            <section id="options-panel" role="tabpanel" aria-labelledby="options-tab" class="editor-panel"></section>
            <section id="props-panel" role="tabpanel" aria-labelledby="props-tab" class="editor-panel" hidden></section>
            <section id="content-panel" role="tabpanel" aria-labelledby="content-tab" class="editor-panel" hidden></section>
            <div class="editor-footer">
                <label class="toggle"><input id="auto-render" type="checkbox" checked> Live preview</label>
                <kbd class="shortcut" title="Render again">Shift + R</kbd>
            </div>
        </aside>

        <dialog id="preset-dialog" aria-labelledby="preset-title">
            <form method="dialog">
                <h2 id="preset-title">Save preset</h2>
                <label class="field-label" for="preset-name">Preset name</label>
                <input id="preset-name" maxlength="60" required autocomplete="off">
                <div class="dialog-actions">
                    <button type="submit" value="cancel" formnovalidate>Cancel</button>
                    <button type="submit" class="primary" value="save">Save preset</button>
                </div>
            </form>
        </dialog>
    @endif
</div>
<div class="toast" id="toast" role="status" hidden></div>
<script>
    window.MalevichPlayground = {{ \Illuminate\Support\Js::from($settings) }};
    {!! file_get_contents(\Malevich\Components\Playground\PlaygroundController::assetsPath().'/studio.js') !!}
</script>
</body>
</html>
