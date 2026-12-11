(() => {
    'use strict';

    const settings = window.__malevichCanvas;
    delete window.__malevichCanvas;
    const root = document.documentElement;
    const send = (type, data) => parent.postMessage({ studio: settings.key, type, data }, '*');
    const summarize = (value) => {
        if (typeof value === 'string') return value.slice(0, 1300);
        if (value instanceof Error) return value.message.slice(0, 1300);
        try {
            return (JSON.stringify(value) ?? String(value)).slice(0, 1300);
        } catch {
            return '[Unserializable value]';
        }
    };
    let messages = 0;
    const log = (level, message) => {
        if (messages++ < 100) send('log', { level, message: message.slice(0, 1600) });
    };

    for (const level of ['debug', 'log', 'info', 'warn', 'error']) {
        const original = console[level];
        console[level] = (...args) => {
            original.apply(console, args);
            log(level, args.slice(0, 6).map(summarize).join(' '));
        };
    }

    addEventListener('error', (event) => {
        if (event.message) log('error', event.message);
        else if (event.target instanceof Element) {
            log('warn', 'Asset failed to load: ' + (event.target.getAttribute('src') || event.target.getAttribute('href') || event.target.tagName));
        }
    }, true);
    addEventListener('unhandledrejection', (event) => log('error', summarize(event.reason)));
    addEventListener('securitypolicyviolation', (event) => {
        log('warn', event.violatedDirective + ' blocked ' + event.blockedURI);
    });

    let picking = false;
    let hovered = null;
    const clearHighlight = () => {
        hovered?.removeAttribute('data-pg-highlight');
        hovered = null;
    };
    const applyOptions = (options) => {
        root.classList.toggle('dark', options.dark === true);
        root.dataset.surface = options.surface === 'plain' ? 'plain' : 'dots';
        root.dataset.layout = options.layout === 'flow' ? 'flow' : 'center';
    };
    const viewport = () => send('viewport', { width: innerWidth, height: innerHeight });

    addEventListener('message', (event) => {
        if (event.source !== parent || event.data?.studio !== settings.key) return;
        if (event.data.type === 'options') applyOptions(event.data.data);
        if (event.data.type === 'inspect') {
            picking = event.data.data === true;
            root.classList.toggle('pg-picking', picking);
            if (!picking) clearHighlight();
        }
    });

    const previewElement = (target) => target instanceof Element && target.closest('#pg-content') && target.id !== 'pg-content';
    document.addEventListener('pointerover', (event) => {
        if (!picking) return;
        clearHighlight();
        if (previewElement(event.target)) {
            hovered = event.target;
            hovered.setAttribute('data-pg-highlight', '');
        }
    }, true);
    document.addEventListener('pointerleave', clearHighlight);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && picking) send('cancel-pick', null);
    });
    document.addEventListener('submit', (event) => {
        event.preventDefault();
        log('info', 'Form submission was blocked by the canvas.');
    }, true);
    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) return;

        if (picking && previewElement(target)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            clearHighlight();

            const style = getComputedStyle(target);
            const properties = ['display', 'position', 'color', 'background-color', 'font-family', 'font-size', 'font-weight', 'line-height', 'padding', 'margin', 'border-radius', 'outline-style'];
            const rect = target.getBoundingClientRect();
            const parent = target.parentElement;
            send('element', {
                tag: target.localName,
                size: Math.round(rect.width * 10) / 10 + ' × ' + Math.round(rect.height * 10) / 10 + ' px',
                parent: parent?.id === 'pg-content' ? '' : parent?.localName,
                attributes: Array.from(target.attributes).slice(0, 24).map((attribute) => [attribute.name, attribute.value.slice(0, 1200)]),
                styles: properties.map((property) => [property, style.getPropertyValue(property)]),
            });
            return;
        }

        const link = target.closest('a, area');
        const href = link?.getAttribute('href') ?? link?.getAttribute('xlink:href');
        if (href && !href.startsWith('#')) {
            event.preventDefault();
            log('info', 'Navigation was blocked: ' + href);
        }
    }, true);

    document.addEventListener('DOMContentLoaded', () => {
        send('ready', null);
        viewport();
        addEventListener('resize', viewport);
    });
    applyOptions(settings.options);
})();
