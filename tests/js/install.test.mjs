import { afterEach, beforeEach, expect, test, vi } from 'vitest';

const safari = 'AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.1';
const chrome = 'AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0';

/** Sign-in page opened in a browser: the script runs again, on a page of its own. */
const open = async ({ userAgent = '', maxTouchPoints = 0, install, installed = false } = {}) => {
    vi.stubGlobal('navigator', { userAgent, maxTouchPoints, install });
    vi.stubGlobal('matchMedia', () => ({ matches: installed }));
    vi.resetModules();
    await import('../../assets/js/install.js');
    return document.querySelector('[data-install]');
};
const click = async (box) => {
    box.querySelector('button').click();
    await new Promise((resolve) => setTimeout(resolve));
    return box.querySelector('[data-install-steps]').textContent;
};

beforeEach(() => {
    const steps = ['ios', 'android', 'safari', 'chromium', 'firefox', 'other'];
    document.body.innerHTML = `<div data-install hidden><button data-install-button></button>
        <div data-install-steps></div>${steps.map((name) => `<template data-install-for="${name}">${name}</template>`).join('')}</div>`;
});
afterEach(() => vi.unstubAllGlobals());

test.each([
    ['ios', `Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) ${safari} Mobile/15E148 Safari/604.1`, 5],
    ['ios', `Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) CriOS/157.0 Mobile/15E148 Safari/604.1`, 5],
    ['ios', `Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) ${safari} Safari/605.1.15`, 5],
    ['safari', `Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) ${safari} Safari/605.1.15`, 0],
    ['chromium', `Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) ${chrome} Safari/537.36`, 0],
    ['chromium', `Mozilla/5.0 (Windows NT 10.0; Win64; x64) ${chrome} Safari/537.36 Edg/157.0.0.0`, 10],
    ['android', `Mozilla/5.0 (Linux; Android 10; K) ${chrome} Mobile Safari/537.36`, 5],
    ['android', 'Mozilla/5.0 (Android 16; Mobile; rv:145.0) Gecko/145.0 Firefox/145.0', 5],
    ['firefox', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:145.0) Gecko/20100101 Firefox/145.0', 0],
    ['other', 'Mozilla/5.0 (X11; Linux x86_64; rv:145.0) Gecko/20100101 Firefox/145.0', 0],
])('shows the steps of %s when the browser cannot be asked: %s', async (steps, userAgent, maxTouchPoints) => {
    const box = await open({ userAgent, maxTouchPoints });
    expect(box.hidden).toBe(false);
    expect(await click(box)).toBe(steps);
    expect(await click(box)).toBe(steps);
});

test('the browser is asked first, and its answer is enough, even a refusal', async () => {
    const install = vi.fn();
    const box = await open({ install });
    expect(await click(box)).toBe('');
    install.mockRejectedValue(new DOMException('', 'AbortError'));
    expect(await click(box)).toBe('');
    expect(install).toHaveBeenCalledTimes(2);
    install.mockRejectedValue(new DOMException('', 'DataError'));
    expect(await click(box)).toBe('other');
});

test('an offer of the browser serves once, then the steps are shown', async () => {
    const box = await open();
    const offer = new Event('beforeinstallprompt', { cancelable: true });
    offer.prompt = vi.fn();
    window.dispatchEvent(offer);
    expect(offer.defaultPrevented).toBe(true);
    expect(await click(box)).toBe('');
    expect(offer.prompt).toHaveBeenCalledOnce();
    expect(await click(box)).toBe('other');
    window.dispatchEvent(new Event('appinstalled'));
    expect(box.hidden).toBe(true);
});

test('nothing is offered in the application already installed', async () => {
    expect((await open({ installed: true })).hidden).toBe(true);
});
