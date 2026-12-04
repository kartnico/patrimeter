/* Patrimeter — status page of the administration: the browser asks GitHub for the latest published version and tells
   whether the instance is up to date. The server itself needs no Internet access; the address must be allowed by the
   browser's network (docs/administration.md). Nothing is sent but the request itself. */
(() => {
    'use strict';

    const TIMEOUT = 8000;

    // "v3.14.0" or "3.14.0" -> [3, 14, 0]; null for anything else.
    const parse = (version) => {
        const match = /^v?(\d+)\.(\d+)\.(\d+)$/.exec(String(version).trim());
        return match ? match.slice(1).map(Number) : null;
    };

    // Negative, zero or positive, like a sort function.
    const compare = (a, b) => a[0] - b[0] || a[1] - b[1] || a[2] - b[2];

    document.addEventListener('DOMContentLoaded', () => {
        const output = document.querySelector('[data-version-check]');
        const current = output ? parse(output.dataset.currentVersion) : null;
        if (!output || !current || !window.fetch) {
            return;
        }
        const say = (key, tag = '', url = '') => {
            const message = output.dataset[key] || '';
            if (tag && /^https:\/\/github\.com\/[^/?#]+\/[^/?#]+\/releases\/tag\/[\w.-]+$/.test(url)) {
                const [before, after] = message.split('%version%');
                const link = document.createElement('a');
                link.href = url;
                link.referrerPolicy = 'no-referrer';
                link.textContent = tag.replace(/^v/, '');
                output.replaceChildren(before, link, after || '');
            } else {
                output.textContent = message.replace('%version%', tag.replace(/^v/, ''));
            }
            output.dataset.state = key;
        };
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), TIMEOUT);
        say('checking');
        fetch(output.dataset.versionCheck, {
            headers: { Accept: 'application/vnd.github+json' },
            credentials: 'omit',
            referrerPolicy: 'no-referrer',
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
            .then((release) => {
                const latest = parse(release && release.tag_name);
                if (!latest) {
                    say('unknown');
                } else {
                    const difference = compare(current, latest);
                    say(
                        difference > 0 ? 'ahead' : difference === 0 ? 'upToDate' : 'outdated',
                        release.tag_name.trim(),
                        release.html_url,
                    );
                }
            })
            .catch(() => say('unknown'))
            .finally(() => window.clearTimeout(timer));
    });
})();
