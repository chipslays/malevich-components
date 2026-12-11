(() => {
    'use strict';

    const config = window.MalevichPlayground;
    delete window.MalevichPlayground;
    const $ = (id) => document.getElementById(id);
    const studio = $('studio');
    const storageKey = 'malevich.studio.v1:' + location.pathname + ':';
    const preferredTheme = matchMedia('(prefers-color-scheme: dark)');
    const component = config.component;
    const read = (key, fallback) => {
        try {
            return JSON.parse(localStorage.getItem(storageKey + key)) ?? fallback;
        } catch {
            return fallback;
        }
    };
    const write = (key, value) => {
        try {
            localStorage.setItem(storageKey + key, JSON.stringify(value));
            return true;
        } catch {
            return false;
        }
    };
    const create = (tag, text, className) => {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    };
    const button = (label, action) => {
        const node = create('button', label);
        node.type = 'button';
        node.addEventListener('click', action);
        return node;
    };
    const select = (label, options, value, change) => {
        const node = create('select');
        node.setAttribute('aria-label', label);
        for (const [key, caption] of options) node.add(new Option(caption, key));
        node.value = value;
        node.addEventListener('change', () => change(node.value));
        return node;
    };
    const hint = (text) => create('p', text, 'hint');
    const field = (label, control) => {
        const node = create('label', undefined, 'field');
        node.append(create('span', label, 'field-label'), control);
        return node;
    };
    const chosenTheme = (value) => value === 'dark' || (value === 'system' && preferredTheme.matches);
    const setWorkspaceTheme = () => {
        document.documentElement.dataset.theme = chosenTheme($('ui-theme').value) ? 'dark' : 'light';
    };
    $('ui-theme').value = read('ui-theme', 'system');
    if (!$('ui-theme').value) $('ui-theme').value = 'system';
    $('ui-theme').addEventListener('change', () => {
        write('ui-theme', $('ui-theme').value);
        setWorkspaceTheme();
    });
    preferredTheme.addEventListener('change', setWorkspaceTheme);
    setWorkspaceTheme();

    let toastTimer;
    const toast = (message) => {
        const node = $('toast');
        node.textContent = message;
        node.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { node.hidden = true; }, 2400);
    };
    const copy = async (value) => {
        if (!value) return;
        try {
            await navigator.clipboard.writeText(value);
        } catch {
            const focused = document.activeElement;
            const input = create('textarea');
            input.value = value;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.append(input);
            input.select();
            const copied = document.execCommand('copy');
            input.remove();
            focused?.focus();
            if (!copied) return toast('Clipboard access is unavailable.');
        }
        toast('Copied to clipboard');
    };

    const mobilePanel = (panel) => {
        studio.dataset.mobile = panel;
        for (const control of document.querySelectorAll('[data-mobile-panel]')) {
            control.setAttribute('aria-pressed', String(control.dataset.mobilePanel === panel));
        }
    };
    for (const control of document.querySelectorAll('[data-mobile-panel]')) {
        control.addEventListener('click', () => mobilePanel(control.dataset.mobilePanel));
    }

    const links = Array.from(document.querySelectorAll('[data-component]'));
    const search = $('component-search');
    const groups = document.querySelectorAll('[data-component-group]');
    const savedFavorites = read('favorites', []);
    const favorites = new Set(Array.isArray(savedFavorites) ? savedFavorites : []);
    const filterCatalogue = () => {
        const tokens = search.value.toLowerCase().trim().split(/\s+/);
        for (const link of links) link.hidden = !tokens.every((token) => link.dataset.component.toLowerCase().includes(token));
        for (const group of groups) group.hidden = !group.querySelector('.component-link:not([hidden])');
        $('favorites-group').hidden = !!search.value.trim() || !$('favorites-list').children.length;
        $('search-empty').hidden = links.some((link) => !link.hidden) || !search.value.trim();
    };
    const refreshFavorites = () => {
        $('favorites-list').replaceChildren(...links.filter((link) => favorites.has(link.dataset.component)).map((link) => link.cloneNode(true)));
        if (component) {
            const active = favorites.has(component.name);
            $('favorite').setAttribute('aria-pressed', String(active));
        }
        filterCatalogue();
    };
    search.addEventListener('input', filterCatalogue);
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') links.find((link) => !link.hidden)?.click();
        if (event.key === 'Escape') {
            search.value = '';
            filterCatalogue();
        }
    });
    refreshFavorites();

    const updateFocus = (active) => {
        studio.dataset.focus = String(active);
        $('focus-mode')?.setAttribute('aria-pressed', String(active));
        if (active) mobilePanel('canvas');
    };
    matchMedia('(max-width: 960px)').addEventListener('change', (event) => {
        if (event.matches) updateFocus(false);
    });
    addEventListener('keydown', (event) => {
        const editing = event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable]');
        if ((event.key === '/' && !editing) || ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k')) {
            if ($('preset-dialog')?.open) return;
            event.preventDefault();
            updateFocus(false);
            mobilePanel('catalogue');
            search.focus();
            search.select();
        }
        if (event.key === 'Escape' && studio.dataset.focus === 'true' && !editing) updateFocus(false);
    });

    if (!component) return;

    const canvasSettings = $('canvas-settings');
    const closeSettingsOutside = (event) => {
        if (canvasSettings.open && !canvasSettings.contains(event.target)) canvasSettings.open = false;
    };
    document.addEventListener('pointerdown', closeSettingsOutside);
    document.addEventListener('focusin', closeSettingsOutside);
    canvasSettings.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !canvasSettings.open) return;
        event.stopPropagation();
        canvasSettings.open = false;
        canvasSettings.querySelector('summary').focus();
    });

    const openTab = (next, focus = false) => {
        const group = next.closest('[data-tabs]');
        for (const tab of group.querySelectorAll('[role="tab"]')) {
            const active = next === tab;
            tab.tabIndex = active ? 0 : -1;
            tab.setAttribute('aria-selected', String(active));
            $(tab.getAttribute('aria-controls')).hidden = !active;
        }
        if (focus) next.focus();
        if (group.closest('.dock')) updateDock(next.id);
        if (next === $('variants-tab')) renderVariants();
    };
    for (const group of document.querySelectorAll('[data-tabs]')) {
        const tabs = Array.from(group.querySelectorAll('[role="tab"]'));
        for (const tab of tabs) {
            tab.addEventListener('click', () => openTab(tab));
            tab.addEventListener('keydown', (event) => {
                const index = tabs.indexOf(tab);
                const next = {
                    ArrowLeft: tabs[(index + tabs.length - 1) % tabs.length],
                    ArrowRight: tabs[(index + 1) % tabs.length],
                    Home: tabs[0],
                    End: tabs[tabs.length - 1],
                }[event.key];
                if (next) {
                    event.preventDefault();
                    openTab(next, true);
                }
            });
        }
    }

    $('focus-mode').addEventListener('click', () => updateFocus(studio.dataset.focus !== 'true'));
    $('favorite').addEventListener('click', () => {
        if (favorites.has(component.name)) favorites.delete(component.name);
        else favorites.add(component.name);
        write('favorites', [...favorites]);
        refreshFavorites();
    });

    const options = Object.entries(component.options);
    const knownProps = Object.entries(component.props);
    const validAttribute = (key) => /^[a-zA-Z][a-zA-Z0-9_.:-]{0,63}$/.test(key) && !/^(?:attributes$|slot$|bind:)/i.test(key) && !Object.hasOwn(component.options, key);
    const safeSlot = (key) => /^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/.test(key);
    const propTypes = [['text', 'Text'], ['boolean', 'Boolean'], ['number', 'Number'], ['json', 'JSON'], ['null', 'Null']];
    const freshState = () => ({ values: {}, props: {}, content: 'example', slots: structuredClone(component.slots) });
    const restore = (draft) => {
        const restored = freshState();
        for (const [name, values] of options) {
            if (values.includes(draft?.values?.[name])) restored.values[name] = draft.values[name];
        }
        restored.props = Object.fromEntries(Object.entries(draft?.props ?? {}).filter(([key, item]) =>
            validAttribute(key) && propTypes.some(([type]) => type === item?.type) && typeof item.value === 'string'
        ).slice(0, 40));
        if (['example', 'slots', 'empty'].includes(draft?.content)) restored.content = draft.content;
        if (draft?.slots && typeof draft.slots === 'object') {
            restored.slots = Object.fromEntries(Object.entries(draft.slots).filter(([key, item]) => safeSlot(key) && typeof item?.text === 'string').slice(0, 16));
        }
        return restored;
    };
    const draftKey = 'draft:' + component.name;
    const presetKey = 'presets:' + component.name;
    let state = restore(read(draftKey, null));
    let presets = read(presetKey, {});
    if (!presets || typeof presets !== 'object' || Array.isArray(presets)) presets = {};
    let timer;
    let revision = 0;
    let currentResult = null;
    let renderRequest;
    let variantRequest;
    let variantRevision = -1;
    let variantPage = 0;
    let activeFrameKey = '';
    let frameReady = false;
    let picker = false;
    let inspectorData = null;
    let logs = [];
    let dock = 'blade-tab';

    const setStatus = (text, status) => {
        $('render-status').textContent = text;
        $('render-status').dataset.state = status;
    };
    const canvasMessage = (message, error = false) => {
        $('canvas-message').textContent = message;
        $('canvas-message').dataset.error = String(error);
        $('canvas-message').hidden = !message;
        const frame = $('preview-frame');
        if (message) frame.removeAttribute('srcdoc');
        frame.hidden = !!message;
    };
    const invalidate = () => {
        revision++;
        renderRequest?.abort();
        variantRequest?.abort();
        write(draftKey, state);
        setStatus('Changes pending', 'pending');
        clearTimeout(timer);
        if ($('auto-render').checked) {
            timer = setTimeout(() => {
                renderPreview();
                if (!$('variants-panel').hidden) renderVariants();
            }, 240);
        }
    };
    const edit = (operation) => {
        operation();
        invalidate();
    };

    const optionLabels = { true: 'True', false: 'False', '': '(empty string)' };
    const optionLabel = (value) => Object.hasOwn(optionLabels, value) ? optionLabels[value] : value;
    const renderOptions = () => {
        const panel = $('options-panel');
        panel.replaceChildren();
        if (!options.length) panel.append(hint('This component has no declared option values. Use Props to pass attributes.'));
        for (const [name, values] of options) {
            let inherited = 'Inherit value';
            if (state.content === 'example' && Object.hasOwn(component.exampleValues, name)) {
                inherited = 'Example · ' + optionLabel(component.exampleValues[name]);
            } else if (Object.hasOwn(component.defaults, name)) {
                inherited = 'Default · ' + optionLabel(component.defaults[name]);
            }
            const choices = [['', inherited], ...values.map((value, index) => [String(index), optionLabel(value)])];
            const control = select(name, choices, Object.hasOwn(state.values, name) ? String(values.indexOf(state.values[name])) : '', (index) => edit(() => {
                if (index === '') delete state.values[name];
                else state.values[name] = values[Number(index)];
            }));
            panel.append(field(name, control));
        }
    };
    const propSeed = (entry) => {
        const type = entry?.type ?? 'text';
        return {
            type,
            value: type === 'null' ? '' : type === 'json' ? JSON.stringify(entry.value) : String(entry?.value ?? ''),
        };
    };
    const propValue = ({ type, value }) => {
        if (type === 'text') return value;
        if (type === 'boolean') return value === 'true';
        if (type === 'null') return null;
        if (type === 'number') {
            if (value.trim() === '' || !Number.isFinite(Number(value))) throw new Error('Enter a finite number.');
            return Number(value);
        }
        try {
            return JSON.parse(value);
        } catch {
            throw new Error('Enter valid JSON.');
        }
    };
    const focusProp = (panel, key) => {
        [...panel.querySelectorAll('[data-prop]')].find((node) => node.dataset.prop === key)?.querySelector('select')?.focus();
    };
    const renderProps = () => {
        const panel = $('props-panel');
        panel.replaceChildren();
        const claimed = (key) => Object.hasOwn(state.props, key);
        const addProp = (key, seed) => {
            if (Object.keys(state.props).length >= 40) return toast('The preview supports up to 40 props.');
            if (!validAttribute(key) || claimed(key)) return toast('Enter a unique prop or attribute name.');
            edit(() => { state.props[key] = propSeed(seed); });
            renderProps();
            focusProp(panel, key);
        };
        if (knownProps.length) {
            const known = select('Declared props', [['', 'Choose a declared prop…'], ...knownProps.map(([name, info]) => [
                name,
                name + (info.required ? ' · required' : ''),
            ])], '', (key) => {
                if (key) addProp(key, component.props[key]);
            });
            for (const option of known.options) option.disabled = claimed(option.value);
            panel.append(field('Declared props', known));
        }
        const form = create('form', undefined, 'field-row');
        const input = create('input');
        input.placeholder = 'class, id, aria-label…';
        input.setAttribute('aria-label', 'Attribute name');
        input.maxLength = 64;
        form.append(input, create('button', 'Add'));
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            addProp(input.value.trim());
        });
        panel.append(form);
        const cards = create('div', undefined, 'divided');
        panel.append(cards);
        if (!Object.keys(state.props).length) cards.append(hint('Add a prop to override its default value.'));

        for (const [key, entry] of Object.entries(state.props)) {
            const card = create('div', undefined, 'prop-card');
            card.dataset.prop = key;
            const title = create('div', undefined, 'prop-title');
            const remove = button('Remove', () => {
                edit(() => { delete state.props[key]; });
                renderProps();
                panel.querySelector('input')?.focus();
            });
            remove.setAttribute('aria-label', 'Remove ' + key);
            title.append(create('code', key), remove);
            const values = create('div', undefined, 'prop-values');
            values.append(select(key + ' type', propTypes, entry.type, (type) => {
                edit(() => {
                    entry.value = type === 'boolean' ? 'false' : type === 'json' ? '{}' : type === 'number' ? '0' : '';
                    entry.type = type;
                });
                renderProps();
                focusProp(panel, key);
            }));

            const error = create('p', undefined, 'field-error');
            error.setAttribute('role', 'status');
            const checkValue = () => {
                try {
                    propValue(entry);
                    error.textContent = '';
                } catch (failure) {
                    error.textContent = failure.message;
                }
            };
            const onInput = (value) => {
                edit(() => { entry.value = value; });
                checkValue();
            };
            if (entry.type === 'boolean') {
                values.append(select(key + ' value', [['true', 'True'], ['false', 'False']], entry.value, onInput));
            } else if (entry.type !== 'null') {
                const input = create(entry.type === 'json' ? 'textarea' : 'input');
                input.setAttribute('aria-label', key + ' value');
                input.value = entry.value;
                input.maxLength = 4000;
                if (entry.type === 'number') input.inputMode = 'decimal';
                input.addEventListener('input', () => onInput(input.value));
                values.append(input);
            }
            checkValue();
            card.append(title, values, error);
            cards.append(card);
        }
    };

    const channels = [['example', component.hasExample ? 'Usage example' : 'Default preview'], ['slots', 'Edit slots'], ['empty', 'Empty component']];
    const renderContent = () => {
        const panel = $('content-panel');
        const mode = select('Content source', channels, state.content, (content) => {
            edit(() => { state.content = content; });
            renderContent();
            renderOptions();
            panel.querySelector('select')?.focus();
        });
        panel.replaceChildren(field('Content source', mode));
        if (state.content !== 'slots') {
            const description = {
                example: component.hasExample ? 'Uses the example in the component’s leading Blade comment.' : 'Uses the component name as slot text.',
                empty: 'Renders the component with an empty default slot.',
            };
            panel.append(hint(description[state.content]));
            if (state.content === 'example') {
                panel.append(button('Edit slots', () => {
                    edit(() => { state.content = 'slots'; });
                    renderContent();
                    renderOptions();
                    panel.querySelector('textarea')?.focus();
                }));
            }
            return;
        }

        for (const [name, slot] of Object.entries(state.slots)) {
            const card = create('div', undefined, 'slot-card');
            const title = create('div', undefined, 'prop-title');
            title.append(create('code', name));
            if (name !== 'default') {
                const remove = button('Remove', () => {
                    edit(() => { delete state.slots[name]; });
                    renderContent();
                    panel.querySelector('select')?.focus();
                });
                remove.setAttribute('aria-label', 'Remove ' + name + ' slot');
                title.append(remove);
            }
            const text = create('textarea');
            text.maxLength = 4000;
            text.value = slot.text;
            text.addEventListener('input', () => edit(() => { slot.text = text.value; }));
            card.append(title, field('Text', text));
            if (name !== 'default') {
                const input = create('input');
                input.value = slot.class ?? '';
                input.maxLength = 800;
                input.addEventListener('input', () => edit(() => { slot.class = input.value; }));
                card.append(field('Slot class', input));
            }
            const nested = [['', 'None'], ...config.names.filter((key) => key !== component.name).map((key) => [key, key])];
            card.append(field('Nested component', select(name + ' nested component', nested, slot.component ?? '', (child) => edit(() => { slot.component = child; }))));
            panel.append(card);
        }

        const form = create('form', undefined, 'field-row');
        const input = create('input');
        input.placeholder = 'Slot name';
        input.setAttribute('aria-label', 'New slot name');
        input.maxLength = 64;
        form.append(input, create('button', 'Add slot'));
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const name = input.value.trim();
            if (!safeSlot(name) || Object.hasOwn(state.slots, name)) return toast('Enter a unique slot name.');
            if (Object.keys(state.slots).length >= 16) return toast('The preview supports up to 16 slots.');
            edit(() => { state.slots[name] = { text: '', class: '' }; });
            renderContent();
            Array.from(panel.querySelectorAll('textarea')).at(-1)?.focus();
        });
        panel.append(form);
    };

    const syncPresets = (selected = '') => {
        const control = $('presets');
        control.replaceChildren(new Option('Saved presets', ''));
        for (const name of Object.keys(presets).sort()) control.add(new Option(name, name));
        control.value = selected;
        $('delete-preset').hidden = !selected;
    };
    const syncControls = () => {
        renderOptions();
        renderProps();
        renderContent();
    };
    const useState = (next) => {
        state = next;
        syncControls();
        invalidate();
    };
    $('presets').addEventListener('change', () => {
        const name = $('presets').value;
        $('delete-preset').hidden = !name;
        if (Object.hasOwn(presets, name)) useState(restore(presets[name]));
    });
    $('save-preset').addEventListener('click', () => {
        $('preset-name').value = $('presets').value;
        $('preset-dialog').returnValue = '';
        $('preset-dialog').showModal();
        $('preset-name').select();
    });
    $('preset-dialog').addEventListener('close', () => {
        const name = $('preset-name').value.trim();
        if ($('preset-dialog').returnValue !== 'save' || !name) return;
        if (!Object.hasOwn(presets, name) && Object.keys(presets).length >= 30) return toast('Delete a preset before saving another.');
        presets = { ...presets, [name]: structuredClone(state) };
        if (!write(presetKey, presets)) toast('Saved for this session. Browser storage is unavailable.');
        else toast('Preset saved');
        syncPresets(name);
    });
    $('delete-preset').addEventListener('click', () => {
        delete presets[$('presets').value];
        write(presetKey, presets);
        syncPresets();
        $('presets').focus();
        toast('Preset deleted');
    });
    $('reset').addEventListener('click', () => {
        syncPresets();
        useState(freshState());
        toast('Controls reset');
    });

    const snapshot = (overrides = {}) => ({
        values: { ...state.values, ...overrides },
        attributes: Object.fromEntries(Object.entries(state.props).map(([name, prop]) => {
            try {
                return [name, propValue(prop)];
            } catch (error) {
                throw new Error(name + ': ' + error.message);
            }
        })),
        content: state.content,
        slots: state.content === 'slots' ? state.slots : {},
    });
    async function request(cases, signal, trace = false) {
        const body = JSON.stringify({ component: component.name, cases, trace });
        if (new TextEncoder().encode(body).length > 65536 && cases.length > 1) {
            const middle = Math.ceil(cases.length / 2);
            return [...await request(cases.slice(0, middle), signal, trace), ...await request(cases.slice(middle), signal, trace)];
        }

        const response = await fetch(config.endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.token },
            cache: 'no-store',
            credentials: 'same-origin',
            body,
            signal,
        });
        if (!response.ok) {
            if (response.status === 419) throw new Error('Your session expired. Reload the page and render again.');
            if (response.status === 413) throw new Error('The preview exceeds 64 KiB. Reduce the size of the slot or prop values.');
            if (response.status === 422) {
                const error = await response.json().catch(() => ({}));
                throw new Error(error.message ?? 'Check your preview input.');
            }
            throw new Error('Preview request failed (HTTP ' + response.status + ').');
        }
        return (await response.json()).results;
    }

    const embed = (value) => JSON.stringify(value).replaceAll('<', '\\u003c').replaceAll('>', '\\u003e');
    const cleanOrigin = (value) => {
        try {
            const url = new URL(value, location.href);
            return /^https?:$/.test(url.protocol) ? url.origin : null;
        } catch {
            return null;
        }
    };
    const previewSettings = () => ({
        dark: chosenTheme($('preview-theme').value),
        surface: $('surface').value,
        layout: $('layout').value,
    });
    const assetTemplate = create('template');
    assetTemplate.innerHTML = config.assets.head;
    // The configuration is trusted, but only head resources belong in the canvas.
    const headNodes = [...assetTemplate.content.children].filter((node) => node.matches('link[rel="stylesheet"], link[rel="modulepreload"], style, script'));
    const declaredSources = [location.origin];
    for (const value of Array.isArray(config.origins) ? config.origins : []) {
        if (typeof value === 'string' && /^https?:\/\//i.test(value)) declaredSources.push(cleanOrigin(value));
    }
    const assetSources = [...new Set([...declaredSources, ...headNodes.map((node) => cleanOrigin(node.getAttribute('src') ?? node.getAttribute('href') ?? location.origin))].filter(Boolean))].join(' ');
    const viteClient = headNodes.find((node) => node.matches('script[src*="@vite/client"]'));
    const hotOrigin = viteClient ? cleanOrigin(viteClient.getAttribute('src')) : null;
    const frameDocument = (html, key) => {
        const nonce = Array.from(crypto.getRandomValues(new Uint8Array(18)), (value) => value.toString(16).padStart(2, '0')).join('');
        const nonceSource = "'nonce-" + nonce + "'";
        const scriptSources = config.assets.scripts ? nonceSource + ' ' + assetSources : nonceSource;
        const connect = hotOrigin && config.assets.scripts ? ' ' + hotOrigin + ' ' + hotOrigin.replace(/^http/, 'ws') : " 'none'";
        const csp = "default-src 'none'; script-src " + scriptSources + "; style-src 'unsafe-inline' " + assetSources
            + '; font-src data: ' + assetSources + '; img-src data: blob: ' + assetSources + '; media-src data: blob: ' + assetSources
            + "; connect-src" + connect + "; base-uri 'none'; form-action 'none'; frame-src 'none'; object-src 'none'";
        const settings = previewSettings();
        const htmlTag = '<html lang="en" class="' + (settings.dark ? 'dark' : '') + '" data-surface="' + settings.surface + '" data-layout="' + settings.layout + '">';
        const script = (code) => '<script nonce="' + nonce + '">' + code + '</scr' + 'ipt>';
        const head = headNodes.filter((node) => config.assets.scripts || !node.matches('script, link[rel="modulepreload"]')).map((node) => {
            const asset = node.cloneNode(true);
            if (asset.matches('script')) asset.setAttribute('nonce', nonce);
            return asset.outerHTML;
        }).join('\n');

        return '<!doctype html>' + htmlTag + '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            + '<meta name="referrer" content="no-referrer"><meta http-equiv="Content-Security-Policy" content="' + csp + '">'
            + script('window.__malevichCanvas = ' + embed({ key, options: settings }) + ';\n' + config.bridge)
            + head
            + '<style>'
            + 'html{color-scheme:light;--surface:#f6f7f8;--dot:#d3d8dd;color:#202122}html.dark{color-scheme:dark;--surface:#1f2124;--dot:#3b3e44;color:#eeeef0}'
            + 'html,body{min-height:100%;margin:0}body{background:var(--surface)}html[data-surface="dots"] body{background-image:radial-gradient(var(--dot) 1px,transparent 1px);background-size:16px 16px}'
            + '#pg-stage{box-sizing:border-box;min-height:100vh;padding:20px;min-width:0}html[data-layout="center"] #pg-stage{display:flex;align-items:safe center;justify-content:safe center}'
            + '#pg-content{max-width:100%;min-width:0}.pg-picking #pg-content *{cursor:crosshair!important}[data-pg-highlight]{outline:2px solid #4879d0!important;outline-offset:2px!important}'
            + '</style></head><body><div id="pg-stage"><div id="pg-content"></div></div>'
            + script('(()=>{const t=document.createElement("template");t.innerHTML=' + embed(html) + ';'
                + 'for(const n of t.content.querySelectorAll("script, iframe, frame, object, embed, base, meta, link"))n.remove();'
                + 'document.getElementById("pg-content").append(t.content);})();')
            + '</body></html>';
    };
    const makeKey = () => Array.from(crypto.getRandomValues(new Uint32Array(4)), (value) => value.toString(16)).join('-');
    const post = (type, data) => {
        if (frameReady) $('preview-frame').contentWindow?.postMessage({ studio: activeFrameKey, type, data }, '*');
    };
    const setPicker = (enabled) => {
        picker = enabled;
        $('inspect').setAttribute('aria-pressed', String(enabled));
        $('inspect-label').textContent = enabled ? 'Cancel picking' : 'Pick element';
        post('inspect', enabled);
    };

    const paintCode = (node, source) => {
        const fragments = document.createDocumentFragment();
        const tags = /<!--[\s\S]*?-->|<\/?[a-z][\w:-]*|\/?>/gi;
        let offset = 0;
        for (const match of source.matchAll(tags)) {
            fragments.append(document.createTextNode(source.slice(offset, match.index)));
            const className = match[0].startsWith('<!--') ? 'token-comment' : 'token-tag';
            fragments.append(create('span', match[0], className));
            offset = match.index + match[0].length;
        }
        fragments.append(document.createTextNode(source.slice(offset)));
        node.replaceChildren(fragments);
    };
    const addLog = (level, message) => {
        if (typeof message !== 'string') return;
        logs.push({ level, message: message.slice(0, 4000) });
        if (logs.length > 100) logs.shift();
        $('console-count').textContent = logs.length;
        $('console-count').hidden = false;
    };
    const clearLogs = () => {
        logs = [];
        $('console-count').hidden = true;
    };
    function renderConsole() {
        const node = $('console-result');
        node.replaceChildren();
        node.className = logs.length ? '' : 'dock-empty';
        if (!logs.length) {
            node.textContent = 'Browser logs, blocked actions and render errors appear here.';
            return;
        }
        const list = create('ul', undefined, 'dock-data');
        for (const { level, message } of logs) {
            const row = create('li', level.toUpperCase() + '  ' + message);
            row.dataset.level = level;
            list.append(row);
        }
        node.append(list);
    }
    const inspectLines = () => {
        if (!inspectorData) return [];
        const { tag, size, parent, attributes, styles } = inspectorData;
        return ['<' + tag + '> · ' + size + (parent ? ' · parent <' + parent + '>' : ''), ...attributes.map(([name, value]) => name + '="' + value + '"'), ...styles.map(([key, value]) => key + ': ' + value)];
    };
    const renderInspector = () => {
        const node = $('element-result');
        const lines = inspectLines();
        node.replaceChildren();
        node.className = lines.length ? '' : 'dock-empty';
        if (lines.length === 0) {
            node.textContent = 'Choose “Pick element” and click a node in the preview.';
            return;
        }
        const list = create('ul', undefined, 'dock-data');
        list.append(...lines.map((line) => create('li', line)));
        node.append(list);
    };
    const dockContent = () => ({
        'blade-tab': currentResult?.tag,
        'html-tab': currentResult?.html,
        'element-tab': inspectLines().join('\n'),
        'console-tab': logs.map(({ level, message }) => level.toUpperCase() + '  ' + message).join('\n'),
    })[dock];
    function updateDock(tab) {
        dock = tab;
        $('trace-control').hidden = tab !== 'html-tab';
        $('clear-console').hidden = tab !== 'console-tab';
        if (tab === 'console-tab') renderConsole();
        if (tab === 'element-tab') renderInspector();
        $('copy-dock').disabled = !dockContent();
    }
    $('copy-top').addEventListener('click', () => copy(currentResult?.tag));
    $('copy-dock').addEventListener('click', () => copy(dockContent()));
    $('clear-console').addEventListener('click', () => {
        clearLogs();
        updateDock(dock);
    });

    addEventListener('message', (event) => {
        const message = event.data;
        if (event.source !== $('preview-frame').contentWindow || event.origin !== 'null' || !activeFrameKey || message?.studio !== activeFrameKey) return;
        if (message.type === 'ready') {
            frameReady = true;
            post('options', previewSettings());
            post('inspect', picker);
        } else if (message.type === 'viewport' && Number.isFinite(message.data?.width) && Number.isFinite(message.data?.height)) {
            $('viewport-size').textContent = message.data.width + ' × ' + message.data.height + ' px';
        } else if (message.type === 'log' && ['debug', 'log', 'info', 'warn', 'error'].includes(message.data?.level)) {
            addLog(message.data.level, message.data.message);
            updateDock(dock);
        } else if (message.type === 'cancel-pick') {
            setPicker(false);
            $('inspect').focus();
        } else if (message.type === 'element' && picker) {
            const details = message.data;
            if (typeof details?.tag !== 'string' || typeof details.size !== 'string' || typeof details.parent !== 'string') return;
            const pairs = (items) => Array.isArray(items) ? items.slice(0, 24).filter((item) => Array.isArray(item) && item.length === 2 && item.every((value) => typeof value === 'string')).map((pair) => pair.map((value) => value.slice(0, 1200))) : [];
            inspectorData = { tag: details.tag.slice(0, 100), size: details.size.slice(0, 100), parent: details.parent.slice(0, 100), attributes: pairs(details.attributes), styles: pairs(details.styles) };
            setPicker(false);
            openTab($('element-tab'), true);
        }
    });

    const showResult = (result) => {
        currentResult = result;
        activeFrameKey = '';
        frameReady = false;
        inspectorData = null;
        setPicker(false);
        clearLogs();
        $('viewport-size').textContent = '';
        $('render-metrics').textContent = result ? result.ms + ' ms · ' + result.bytes.toLocaleString() + ' B' : '';
        $('copy-top').disabled = !result?.tag;
        $('inspect').disabled = result?.html == null;
        paintCode($('blade-code'), result?.tag ?? component.tag);
        paintCode($('html-code'), result?.html ?? '');
        for (const warning of result?.warnings ?? []) addLog('warn', warning);
        if (result?.html != null) {
            activeFrameKey = makeKey();
            canvasMessage('');
            $('preview-frame').srcdoc = frameDocument(result.html, activeFrameKey);
            setStatus(result.html ? 'Rendered' : 'Rendered empty', 'ok');
        }
        updateDock(dock);
    };
    async function renderPreview() {
        clearTimeout(timer);
        renderRequest?.abort();
        const controller = new AbortController();
        renderRequest = controller;
        setStatus('Rendering…', 'working');
        try {
            const [result] = await request([snapshot()], controller.signal, $('trace').checked);
            if (controller.signal.aborted) return;
            showResult(result);
            if (result.error) {
                canvasMessage(result.error, true);
                addLog('error', result.error);
                updateDock(dock);
                setStatus('Render failed', 'error');
            }
        } catch (error) {
            if (controller.signal.aborted) return;
            showResult(null);
            canvasMessage(error.message, true);
            addLog('error', error.message);
            updateDock(dock);
            setStatus('Render failed', 'error');
        }
    }

const setWidth = () => {
        const mode = $('viewport').value;
        const width = mode === 'custom' ? Math.min(1920, Math.max(240, Number($('viewport-custom').value) || 640)) : Number(mode);
        $('viewport-custom').hidden = mode !== 'custom';
        $('preview-frame').style.width = width ? width + 'px' : '100%';
        write('canvas-viewport', [mode, $('viewport-custom').value]);
    };
    const canvasPreferences = read('canvas-settings', {});
    for (const id of ['preview-theme', 'surface', 'layout']) {
        const control = $(id);
        control.value = [...control.options].some((option) => option.value === canvasPreferences?.[id]) ? canvasPreferences[id] : control.options[0].value;
        control.addEventListener('change', () => {
            write('canvas-settings', Object.fromEntries(['preview-theme', 'surface', 'layout'].map((key) => [key, $(key).value])));
            refreshCanvasSettings();
        });
    }
    const refreshCanvasSettings = () => {
        post('options', previewSettings());
        variantRevision = -1;
        if (!$('variants-panel').hidden) renderVariants();
    };
    preferredTheme.addEventListener('change', refreshCanvasSettings);
    const widthPref = read('canvas-viewport', []);
    $('viewport').value = ['0', '375', '768', '1024', 'custom'].includes(widthPref?.[0]) ? widthPref[0] : '0';
    $('viewport-custom').value = widthPref?.[1] || 640;
    $('viewport').addEventListener('change', setWidth);
    $('viewport-custom').addEventListener('input', setWidth);
    $('viewport-custom').addEventListener('change', () => {
        $('viewport-custom').value = Math.min(1920, Math.max(240, Number($('viewport-custom').value) || 640));
        setWidth();
    });
    $('inspect').disabled = true;
    $('inspect').addEventListener('click', () => setPicker(!picker));
    const refresh = () => {
        renderPreview();
        variantRevision = -1;
        if (!$('variants-panel').hidden) renderVariants();
    };
    $('rerender').addEventListener('click', refresh);
    $('trace').addEventListener('change', renderPreview);
    $('auto-render').addEventListener('change', () => {
        write('auto-render', $('auto-render').checked);
        if ($('auto-render').checked) refresh();
        else clearTimeout(timer);
    });
    $('auto-render').checked = read('auto-render', true) !== false;
    addEventListener('keydown', (event) => {
        if (event.shiftKey && event.key.toLowerCase() === 'r' && !event.target.closest?.('input, textarea, select, [contenteditable]') && !$('preset-dialog').open) {
            event.preventDefault();
            refresh();
        }
        if (event.key === 'Escape' && picker) setPicker(false);
    });

    const axes = options.map(([name]) => [name, name]);
    let firstAxis;
    let secondAxis;
    const availableColumns = () => [['', 'No second option'], ...axes.filter(([name]) => name !== firstAxis?.value)];
    const setVariantAxes = () => {
        if (!options.length) return;
        firstAxis = select('First option', axes, axes[0][0], () => {
            const selected = secondAxis.value;
            secondAxis.replaceChildren(...availableColumns().map(([name, label]) => new Option(label, name)));
            secondAxis.value = selected === firstAxis.value ? '' : selected;
            resetVariants();
        });
        secondAxis = select('Second option', availableColumns(), '', resetVariants);
        $('variant-controls').append(field('Option', firstAxis), field('Compare with', secondAxis));
    };
    function resetVariants() {
        variantPage = 0;
        variantRevision = -1;
        renderVariants();
    }
    $('variant-prev').addEventListener('click', () => {
        variantPage--;
        variantRevision = -1;
        renderVariants();
    });
    $('variant-next').addEventListener('click', () => {
        variantPage++;
        variantRevision = -1;
        renderVariants();
    });
    const variantCard = (result, values) => {
        const label = Object.entries(values).map(([name, value]) => name + '=' + JSON.stringify(value)).join(' · ');
        const card = create('article', undefined, 'variant-card');
        if (result.error) card.append(create('div', result.error, 'variant-error'));
        else {
            const iframe = create('iframe');
            iframe.setAttribute('sandbox', 'allow-scripts');
            iframe.referrerPolicy = 'no-referrer';
            iframe.title = label;
            iframe.srcdoc = frameDocument(result.html ?? '', makeKey());
            card.append(iframe);
        }
        const footer = create('footer');
        footer.append(create('code', label), button('Use', () => {
            edit(() => { state.values = { ...state.values, ...values }; });
            renderOptions();
            openTab($('preview-tab'), true);
            renderPreview();
        }));
        card.append(footer);
        return card;
    };
    async function renderVariants() {
        if (!options.length) {
            $('variant-status').textContent = 'This component has no declared variants.';
            return;
        }
        if (variantRevision === revision) return;
        variantRequest?.abort();
        const controller = new AbortController();
        variantRequest = controller;
        const first = firstAxis.value;
        const second = secondAxis.value;
        const rows = component.options[first];
        const columns = second ? component.options[second] : null;
        const total = rows.length * (columns?.length || 1);
        const size = 8;
        const maxPage = Math.max(0, Math.ceil(total / size) - 1);
        variantPage = Math.max(0, Math.min(variantPage, maxPage));
        const start = variantPage * size;
        const end = Math.min(total, start + size);
        const combinations = [];
        for (let index = start; index < end; index++) {
            const row = { [first]: rows[Math.floor(index / (columns?.length || 1))] };
            if (columns) row[second] = columns[index % columns.length];
            combinations.push(row);
        }
        $('variant-grid').replaceChildren();
        $('variant-status').textContent = 'Rendering ' + combinations.length + ' variants…';
        $('variant-pages').hidden = maxPage === 0;
        $('variant-prev').disabled = variantPage === 0;
        $('variant-next').disabled = variantPage === maxPage;
        $('variant-page-label').textContent = (variantPage + 1) + ' / ' + (maxPage + 1);
        try {
            const results = await request(combinations.map(snapshot), controller.signal);
            if (controller.signal.aborted) return;
            $('variant-grid').replaceChildren(...results.map((result, index) => variantCard(result, combinations[index])));
            $('variant-status').textContent = (start + 1) + '–' + end + ' of ' + total + ' variants';
            variantRevision = revision;
        } catch (error) {
            if (!controller.signal.aborted) $('variant-status').textContent = error.message;
        }
    }

    if (config.assets.issue) {
        $('asset-warning').textContent = config.assets.issue;
        $('asset-warning').hidden = false;
    }
    setWidth();
    syncPresets();
    syncControls();
    setVariantAxes();
    renderPreview();
})();
