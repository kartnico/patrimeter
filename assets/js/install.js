/*
 * "Install the application" on the sign-in page. A click opens the installation of the browser where a site may ask
 * for it (Chrome, Edge and the browsers built like them); elsewhere (iPhone, iPad, Safari, Firefox), or while the
 * browser is not ready to install, it shows the steps in the menus of this browser. Nothing works offline: there is
 * no service worker, hence no page kept on the device.
 */
(() => {
    'use strict';

    /** Whose steps to show: iOS, Android, Safari on a Mac, a Chromium on a computer, Firefox on Windows, or another. */
    const platform = ({ userAgent, maxTouchPoints }) => {
        // An iPad introduces itself as a Mac, but a Mac has no touch screen.
        if (/iPhone|iPad|iPod/.test(userAgent) || (/Macintosh/.test(userAgent) && maxTouchPoints > 1)) {
            return 'ios';
        }
        if (/Android/.test(userAgent)) {
            return 'android';
        }
        if (/Firefox\//.test(userAgent)) {
            return /Windows/.test(userAgent) ? 'firefox' : 'other';
        }
        if (/Chrome\//.test(userAgent)) {
            return 'chromium';
        }
        return /Macintosh.*Safari\//.test(userAgent) ? 'safari' : 'other';
    };

    const box = document.querySelector('[data-install]');
    const installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    if (!box || installed) {
        return;
    }

    // Offer of the browser (Chromium): it comes once the browser finds the site installable, and serves once.
    let offer = null;
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        offer = event;
    });
    window.addEventListener('appinstalled', () => {
        box.hidden = true;
    });

    /** True if the browser took over, whatever the user answered it. */
    const askBrowser = async () => {
        try {
            if (offer) {
                const accepted = offer.prompt();
                offer = null;
                await accepted;
                return true;
            }
            if (typeof navigator.install === 'function') {
                await navigator.install();
                return true;
            }
        } catch (error) {
            return error.name === 'AbortError';
        }
        return false;
    };

    box.querySelector('[data-install-button]').addEventListener('click', async () => {
        if (!(await askBrowser())) {
            const steps = box.querySelector(`[data-install-for="${platform(navigator)}"]`);
            box.querySelector('[data-install-steps]').replaceChildren(steps.content.cloneNode(true));
        }
    });
    box.hidden = false;
})();
