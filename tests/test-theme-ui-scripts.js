const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const authThemeScript = fs.readFileSync(
    path.join(__dirname, '..', 'public', 'assets', 'js', 'auth-theme.js'),
    'utf8'
);
const landingScript = fs.readFileSync(
    path.join(__dirname, '..', 'public', 'assets', 'js', 'landing.js'),
    'utf8'
);

function createStorage(initial = {}) {
    const store = new Map(Object.entries(initial));
    return {
        getItem(k) {
            return store.has(k) ? store.get(k) : null;
        },
        setItem(k, v) {
            store.set(k, String(v));
        },
        removeItem(k) {
            store.delete(k);
        },
    };
}

function makeElement(attrs = {}) {
    const listeners = {};
    const el = {
        attributes: { ...attrs },
        textContent: '',
        hidden: false,
        focusCalls: 0,
        focus() {
            this.focusCalls += 1;
        },
        setAttribute(k, v) {
            this.attributes[k] = String(v);
        },
        getAttribute(k) {
            return Object.prototype.hasOwnProperty.call(this.attributes, k)
                ? this.attributes[k]
                : null;
        },
        addEventListener(type, fn) {
            listeners[type] = fn;
        },
        querySelector() {
            return null;
        },
        trigger(type, ev = {}) {
            if (listeners[type]) {
                listeners[type]({ preventDefault() {}, ...ev });
            }
        },
    };
    return el;
}

// 1. Test auth-theme.js (Dark -> Light -> Dark + class toggle sync + lifedesk-theme persistence)
{
    const storage = createStorage({ 'lifedesk-theme': 'dark', 'lifedesk-landing-lang': 'en' });
    const classes = new Set();
    let offsetReads = 0;
    const root = {
        dataset: { theme: 'dark' },
        style: { colorScheme: 'dark' },
        classList: {
            add(c) { classes.add(c); },
            remove(c) { classes.delete(c); },
        },
        get offsetWidth() {
            offsetReads += 1;
            assert.equal(classes.has('ld-theme-switching'), true, 'ld-theme-switching must be active during layout flush.');
            return 100;
        },
    };
    const toggle = makeElement({ 'aria-pressed': 'true', 'aria-label': 'Switch to light theme' });
    const status = makeElement();

    vm.runInNewContext(authThemeScript, {
        document: {
            documentElement: root,
            querySelector(sel) {
                if (sel === '[data-theme-toggle]') return toggle;
                if (sel === '[data-theme-status]') return status;
                return null;
            },
        },
        window: {
            localStorage: storage,
            matchMedia: () => ({ matches: false, addEventListener() {} }),
        },
    });

    toggle.trigger('click');
    assert.equal(root.dataset.theme, 'light');
    assert.equal(storage.getItem('lifedesk-theme'), 'light');
    assert.equal(storage.getItem('lifedesk-landing-lang'), 'en', 'Theme toggle must not change landing language.');
    assert.equal(toggle.getAttribute('aria-pressed'), 'false');
    assert.equal(toggle.getAttribute('aria-label'), 'Switch to dark theme');
    assert.equal(classes.has('ld-theme-switching'), false);
    assert.equal(offsetReads, 1);

    toggle.trigger('click');
    assert.equal(root.dataset.theme, 'dark');
    assert.equal(storage.getItem('lifedesk-theme'), 'dark');
    assert.equal(toggle.getAttribute('aria-pressed'), 'true');
    assert.equal(offsetReads, 2);
}

// 2. Test landing.js (synchronized theme toggle + independent lifedesk-landing-lang)
{
    const storage = createStorage({ 'lifedesk-theme': 'dark', 'lifedesk-landing-lang': 'id' });
    const classes = new Set();
    let offsetReads = 0;
    const root = {
        lang: 'id',
        dataset: { theme: 'dark', lang: 'id' },
        style: { colorScheme: 'dark' },
        classList: {
            add(c) { classes.add(c); },
            remove(c) { classes.delete(c); },
        },
        get offsetWidth() {
            offsetReads += 1;
            assert.equal(classes.has('ld-land-theme-switching'), true, 'ld-land-theme-switching must be active during layout flush.');
            return 100;
        },
    };
    const themeToggle = makeElement();
    const idBtn = makeElement({ 'data-lang-switch': 'id', 'aria-pressed': 'true' });
    const enBtn = makeElement({ 'data-lang-switch': 'en', 'aria-pressed': 'false' });

    vm.runInNewContext(landingScript, {
        document: {
            documentElement: root,
            title: '',
            querySelector(sel) {
                if (sel === '[data-theme-toggle]') return themeToggle;
                return null;
            },
            querySelectorAll(sel) {
                if (sel === '[data-lang-switch]') return [idBtn, enBtn];
                return [];
            },
            addEventListener() {},
        },
        window: {
            localStorage: storage,
            matchMedia: () => ({ matches: false, addEventListener() {} }),
        },
    });

    enBtn.trigger('click');
    assert.equal(root.lang, 'en');
    assert.equal(storage.getItem('lifedesk-landing-lang'), 'en');
    assert.equal(storage.getItem('lifedesk-theme'), 'dark', 'Language switch must not mutate lifedesk-theme.');

    themeToggle.trigger('click');
    assert.equal(root.dataset.theme, 'light');
    assert.equal(storage.getItem('lifedesk-theme'), 'light');
    assert.equal(root.lang, 'en', 'Theme switch must not mutate landing language.');
    assert.equal(classes.has('ld-land-theme-switching'), false);
    assert.equal(offsetReads, 1);
}

process.stdout.write('Landing and Login theme UI script tests passed.\n');
