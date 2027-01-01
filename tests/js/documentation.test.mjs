// Online documentation: the version shown by its GitHub shortcut, asked for again every hour (documentation/github.js).
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

const NOW = Date.parse('2027-01-15T12:00:00Z');
const MINUTE = 60_000;

/** Page opened in a tab that already read a version: the script runs again. */
const open = async () => {
    vi.resetModules();
    await import('../../documentation/github.js');
};

beforeEach(() => {
    vi.useFakeTimers({ now: NOW });
    sessionStorage.clear();
    sessionStorage.setItem('/fr/.__source', '{"version":"v4.7.0"}');
    sessionStorage.setItem('/fr/.__palette', '{"index":1}');
});
afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
});

test('a version read before the last hour is forgotten, and nothing else', async () => {
    sessionStorage.setItem('patrimeter.github', String(NOW - 61 * MINUTE));
    await open();
    expect(sessionStorage.getItem('/fr/.__source')).toBeNull();
    expect(sessionStorage.getItem('/fr/.__palette')).toBe('{"index":1}');
});

test('a tab opened before this script forgets it at once, then keeps the new one for an hour', async () => {
    await open();
    expect(sessionStorage.getItem('/fr/.__source')).toBeNull();
    sessionStorage.setItem('/fr/.__source', '{"version":"v4.8.0"}');
    vi.setSystemTime(NOW + 59 * MINUTE);
    await open();
    expect(sessionStorage.getItem('/fr/.__source')).toBe('{"version":"v4.8.0"}');
});

test('a browser that refuses the storage still opens the page', async () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
        throw new DOMException('refused', 'SecurityError');
    });
    await expect(open()).resolves.toBeUndefined();
});
