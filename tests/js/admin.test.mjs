import { afterEach, beforeAll, expect, test, vi } from 'vitest';

beforeAll(async () => {
    await import('../../assets/js/admin.js');
});
afterEach(() => {
    vi.unstubAllGlobals();
    document.body.replaceChildren();
});

test.each([
    ['v3.13.0', 'ahead'],
    ['v3.14.0', 'upToDate'],
    ['v3.14.1', 'outdated'],
    ['invalid', 'unknown'],
])('compares the installed preview with %s', async (tag, state) => {
    const url = `https://github.com/example/project/releases/tag/${tag}`;
    vi.stubGlobal('fetch', async () => ({ ok: true, json: async () => ({ tag_name: tag, html_url: url }) }));
    const output = document.createElement('span');
    output.dataset.versionCheck = '/latest';
    output.dataset.currentVersion = '3.14.0';
    output.dataset[state] = state === 'unknown' ? 'Version inconnue' : 'Version stable %version% (GitHub)';
    document.body.append(output);
    document.dispatchEvent(new Event('DOMContentLoaded'));
    await vi.waitFor(() => expect(output.dataset.state).toBe(state));
    const link = output.querySelector('a');
    if (state === 'unknown') {
        expect(link).toBeNull();
    } else {
        expect(link.href).toBe(url);
        expect(link.textContent).toBe(tag.slice(1));
        expect(output.textContent).toBe(`Version stable ${tag.slice(1)} (GitHub)`);
    }
});

test.each([undefined, 'https://unexpected.example/release'])(
    'shows plain version text for an untrusted release URL',
    async (url) => {
        vi.stubGlobal('fetch', async () => ({ ok: true, json: async () => ({ tag_name: 'v3.14.0', html_url: url }) }));
        document.body.innerHTML =
            '<span data-version-check="/latest" data-current-version="3.14.0" data-up-to-date="Stable %version%"></span>';
        document.dispatchEvent(new Event('DOMContentLoaded'));
        await vi.waitFor(() => expect(document.body.textContent).toBe('Stable 3.14.0'));
        expect(document.querySelector('a')).toBeNull();
    },
);
