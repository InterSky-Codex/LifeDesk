const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const appScript = fs.readFileSync(
    path.join(__dirname, '..', 'public', 'assets', 'js', 'app.js'),
    'utf8'
);

function createThemeApp(preference, systemPrefersLight, theme) {
    const listeners = {};
    const root = {
        dataset: { themePreference: preference, theme, navOpen: 'false' },
        style: {},
    };
    const themeToggle = {
        disabled: false,
        attributes: {},
        addEventListener(event, listener) {
            listeners[event] = listener;
        },
        setAttribute(name, value) {
            this.attributes[name] = value;
        },
        querySelector() {
            return null;
        },
    };
    const colorSchemeQuery = {
        matches: systemPrefersLight,
        listener: null,
        addEventListener(event, listener) {
            this.listener = listener;
        },
    };
    const mobileQuery = {
        matches: false,
        addEventListener() {},
    };
    const document = {
        documentElement: root,
        activeElement: null,
        querySelector(selector) {
            if (selector === '[data-theme-toggle]') {
                return themeToggle;
            }
            return null;
        },
        querySelectorAll() {
            return [];
        },
        addEventListener() {},
    };
    const requests = [];
    const context = {
        document,
        window: {
            matchMedia(query) {
                return query.includes('prefers-color-scheme')
                    ? colorSchemeQuery
                    : mobileQuery;
            },
        },
        URLSearchParams,
        fetch: async (url, options) => {
            requests.push({ url, options });
            const body = new URLSearchParams(options.body);
            return {
                ok: true,
                headers: { get: () => 'application/json' },
                json: async () => ({ theme: body.get('theme') }),
            };
        },
    };

    vm.runInNewContext(appScript, context);

    return { root, themeToggle, colorSchemeQuery, listeners, requests };
}

async function main() {
    const system = createThemeApp('system', false, 'dark');
    system.colorSchemeQuery.matches = true;
    system.colorSchemeQuery.listener();
    assert.equal(system.root.dataset.theme, 'light', 'System theme did not follow light OS preference.');
    system.colorSchemeQuery.matches = false;
    system.colorSchemeQuery.listener();
    assert.equal(system.root.dataset.theme, 'dark', 'System theme did not follow dark OS preference.');

    const light = createThemeApp('light', false, 'light');
    light.colorSchemeQuery.listener();
    assert.equal(light.root.dataset.theme, 'light', 'Explicit light theme followed the OS preference.');

    const dark = createThemeApp('dark', true, 'dark');
    dark.colorSchemeQuery.listener();
    assert.equal(dark.root.dataset.theme, 'dark', 'Explicit dark theme followed the OS preference.');

    await system.listeners.click();
    assert.equal(system.root.dataset.themePreference, 'light', 'Theme toggle did not persist the explicit choice.');
    assert.equal(system.root.dataset.theme, 'light', 'Theme toggle did not apply the explicit choice.');
    assert.equal(system.requests.length, 1, 'Theme toggle did not issue exactly one request.');
    assert.equal(system.requests[0].url, '/settings/preferences/theme');
    assert.equal(system.requests[0].options.method, 'POST');
    assert.equal(new URLSearchParams(system.requests[0].options.body).get('theme'), 'light');
}

main().then(() => {
    process.stdout.write('Theme preference tests passed.\n');
}).catch((error) => {
    process.stderr.write(`${error.stack}\n`);
    process.exitCode = 1;
});
