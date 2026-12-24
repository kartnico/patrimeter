import { afterEach, beforeEach, expect, test, vi } from 'vitest';

const safari = 'AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.1';
const chrome = 'AppleWebKit/537.36 (KHTML, like Gecko) Chrome/157.0.0.0';
const linuxFirefox = 'Mozilla/5.0 (X11; Linux x86_64; rv:145.0) Gecko/20100101 Firefox/145.0';

/** Page opened in a browser (offers: one that offers to install the sites it can): the script runs again, on its own page. */
const open = async ({
    userAgent = '',
    touch = 0,
    install,
    display = 'browser',
    quiet = false,
    offers = false,
} = {}) => {
    vi.stubGlobal('navigator', { userAgent, maxTouchPoints: touch, install });
    vi.stubGlobal('matchMedia', (query) => ({ matches: query.includes(`(display-mode: ${display})`) }));
    if (offers) {
        vi.stubGlobal('onbeforeinstallprompt', null);
    }
    document.querySelector('[data-install]').toggleAttribute('data-install-quiet', quiet);
    vi.resetModules();
    await import('../../assets/js/install.js');
    return document.querySelector('[data-install]');
};
const steps = (menu) => menu.querySelector('[data-install-steps]').textContent;
const button = (menu) => menu.querySelector('[data-install-button]');
const click = async (menu) => {
    button(menu).click();
    await new Promise((resolve) => setTimeout(resolve));
};
const makeOffer = () => {
    const offer = new Event('beforeinstallprompt', { cancelable: true });
    offer.prompt = vi.fn();
    window.dispatchEvent(offer);
    return offer;
};

beforeEach(() => {
    const names = ['ios', 'android', 'safari', 'edge', 'chromium', 'firefox', 'other'];
    document.body.innerHTML = `<details data-install hidden><button data-install-button hidden></button>
        <div data-install-steps></div>${names.map((name) => `<template data-install-for="${name}">${name}</template>`).join('')}</details>`;
});
afterEach(() => vi.unstubAllGlobals());

test.each([
    ['ios', `Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) ${safari} Mobile/15E148 Safari/604.1`, 5],
    ['ios', `Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) CriOS/157.0 Mobile/15E148 Safari/604.1`, 5],
    [
        'ios',
        `Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) ${safari} EdgiOS/157.0 Mobile/15E148 Safari/604.1`,
        5,
    ],
    ['ios', `Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) ${safari} Safari/605.1.15`, 5],
    ['safari', `Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) ${safari} Safari/605.1.15`, 0],
    ['chromium', `Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) ${chrome} Safari/537.36`, 0],
    ['chromium', `Mozilla/5.0 (Windows NT 10.0; Win64; x64) ${chrome} Safari/537.36`, 10],
    ['edge', `Mozilla/5.0 (Windows NT 10.0; Win64; x64) ${chrome} Safari/537.36 Edg/157.0.0.0`, 10],
    ['android', `Mozilla/5.0 (Linux; Android 10; K) ${chrome} Mobile Safari/537.36`, 5],
    ['android', 'Mozilla/5.0 (Android 16; Mobile; rv:145.0) Gecko/145.0 Firefox/145.0', 5],
    ['firefox', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:145.0) Gecko/20100101 Firefox/145.0', 0],
    ['other', linuxFirefox, 0],
])('shows the steps of %s when the browser cannot be asked: %s', async (name, userAgent, touch) => {
    const menu = await open({ userAgent, touch });
    expect(menu.hidden).toBe(false);
    expect(button(menu).hidden).toBe(true);
    expect(steps(menu)).toBe(name);
});

test('a browser that installs on request gets a button, that stays after a refusal but not after a failure', async () => {
    const install = vi.fn();
    const menu = await open({ install });
    expect(button(menu).hidden).toBe(false);
    expect(steps(menu)).toBe('');
    await click(menu);
    install.mockRejectedValue(new DOMException('', 'AbortError'));
    await click(menu);
    expect(install).toHaveBeenCalledTimes(2);
    expect(button(menu).hidden).toBe(false);
    install.mockRejectedValue(new DOMException('', 'DataError'));
    await click(menu);
    expect(button(menu).hidden).toBe(true);
    expect(steps(menu)).toBe('other');
});

test('an offer of the browser replaces the steps, and serves once', async () => {
    const menu = await open();
    const offer = makeOffer();
    expect(offer.defaultPrevented).toBe(true);
    expect(button(menu).hidden).toBe(false);
    expect(steps(menu)).toBe('');
    await click(menu);
    expect(offer.prompt).toHaveBeenCalledOnce();
    expect(button(menu).hidden).toBe(true);
    expect(steps(menu)).toBe('other');
    window.dispatchEvent(new Event('appinstalled'));
    expect(menu.hidden).toBe(true);
});

test.each(['standalone', 'minimal-ui'])(
    'nothing is offered in the application installed, in a %s window',
    async (display) => {
        expect((await open({ display })).hidden).toBe(true);
    },
);

test('once signed in, the icon is only there where it leads somewhere', async () => {
    const iPhone = `Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) ${safari} Mobile/15E148 Safari/604.1`;
    const windows = `Mozilla/5.0 (Windows NT 10.0; Win64; x64) ${chrome} Safari/537.36`;
    expect((await open({ userAgent: iPhone, quiet: true })).hidden).toBe(false);
    expect((await open({ userAgent: linuxFirefox, quiet: true })).hidden).toBe(true);
    // A browser that makes offers has none for an application already installed.
    expect((await open({ userAgent: windows, offers: true })).hidden).toBe(false);
    const menu = await open({ userAgent: windows, offers: true, quiet: true });
    expect(menu.hidden).toBe(true);
    makeOffer();
    expect(menu.hidden).toBe(false);
    expect(button(menu).hidden).toBe(false);
    expect((await open({ userAgent: windows, offers: true, quiet: true, install: vi.fn() })).hidden).toBe(false);
});
