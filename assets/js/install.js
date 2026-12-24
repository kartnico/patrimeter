/*
 * "Install the application", in the top bar. The panel holds the button of the browser where a site may ask for its
 * installation (Chrome, Edge and the browsers built like them, on a computer or on Android); elsewhere (every browser of
 * an iPhone or an iPad, Safari, Firefox), or while the browser is not ready to install, the steps in the menus of this
 * browser. Nothing works offline: there is no service worker, hence no page kept on the device.
 */
(() => {
    'use strict';

    /** Whose steps to show: iOS, Android, Safari on a Mac, Edge or another Chromium on a computer, Firefox on Windows, or another. */
    const platform = ({ userAgent, maxTouchPoints }) => {
        // On an iPhone, Edge, Chrome and Firefox install like Safari, from the share menu of the system. An iPad
        // introduces itself as a Mac, but a Mac has no touch screen.
        if (/iPhone|iPad|iPod/.test(userAgent) || (/Macintosh/.test(userAgent) && maxTouchPoints > 1)) {
            return 'ios';
        }
        if (/Android/.test(userAgent)) {
            return 'android';
        }
        if (/Firefox\//.test(userAgent)) {
            return /Windows/.test(userAgent) ? 'firefox' : 'other';
        }
        if (/Edg\//.test(userAgent)) {
            return 'edge';
        }
        if (/Chrome\//.test(userAgent)) {
            return 'chromium';
        }
        return /Macintosh.*Safari\//.test(userAgent) ? 'safari' : 'other';
    };

    const menu = document.querySelector('[data-install]');
    // Window of the application already installed: "minimal-ui" is the one of Firefox.
    const installed = window.matchMedia('(display-mode: standalone), (display-mode: minimal-ui)').matches;
    if (!menu || installed || navigator.standalone === true) {
        return;
    }

    const button = menu.querySelector('[data-install-button]');
    const steps = menu.querySelector('[data-install-steps]');
    const browser = platform(navigator);
    // Ways to ask the browser: its own offer (Chromium: it comes with the page unless the application is already
    // installed, and serves once), or a request at any time (Chromium on a computer).
    let offer = null;
    let request = typeof navigator.install === 'function' ? () => navigator.install() : null;

    /** The button if the browser can be asked, otherwise the steps. */
    const refresh = () => {
        const canAsk = offer !== null || request !== null;
        button.hidden = !canAsk;
        steps.replaceChildren(
            ...(canAsk ? [] : [menu.querySelector(`[data-install-for="${browser}"]`).content.cloneNode(true)]),
        );
    };

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        offer = event;
        refresh();
        menu.hidden = false;
    });
    window.addEventListener('appinstalled', () => {
        menu.hidden = true;
    });
    button.addEventListener('click', async () => {
        try {
            const answer = offer ? offer.prompt() : request();
            offer = null;
            await answer;
        } catch (error) {
            // The user may refuse, and ask again later; any other reason will not go away.
            request = error.name === 'AbortError' ? request : null;
        }
        refresh();
    });
    refresh();
    // Once signed in, no icon where it would lead nowhere: a browser that cannot install, or one that makes offers and
    // has not made any, because the application is already installed.
    const waiting = request === null && 'onbeforeinstallprompt' in window;
    menu.hidden = menu.hasAttribute('data-install-quiet') && (browser === 'other' || waiting);
})();
