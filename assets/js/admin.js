/* Patrimeter — administration. Status page: the browser asks GitHub for the latest published version and tells
   whether the instance is up to date. The server itself needs no Internet access; the address must be allowed by the
   browser's network (docs/administration.md). Nothing is sent but the request itself. Settings page: a group with a
   change not saved yet says so beside its button. Users page: the accounts ticked for one action. */
(() => {
    'use strict';

    // A field whose value differs from the one the page was given.
    const changed = (field) => {
        if (field.type === 'checkbox' || field.type === 'radio') {
            return field.checked !== field.defaultChecked;
        }
        if (field.tagName === 'SELECT') {
            return [...field.options].some((option) => option.selected !== option.defaultSelected);
        }
        return field.type !== 'hidden' && 'defaultValue' in field && field.value !== field.defaultValue;
    };
    // Users: the button of the action says how many accounts are ticked; "Tout cocher" ticks the rows shown (the
    // filters of admin-table.js hide the others).
    const watchBulk = (form) => {
        const boxes = () => [...document.querySelectorAll(`input[form="${form.id}"][name="ids[]"]`)];
        const shown = () => boxes().filter((box) => !box.closest('tr')?.hidden);
        const all = form.querySelector('[data-select-all]');
        const submit = form.querySelector('[type="submit"]');
        const label = submit.textContent;
        const update = () => {
            const ticked = boxes().filter((box) => box.checked).length;
            submit.textContent = ticked > 0 ? `${label} (${ticked})` : label;
            submit.disabled = ticked === 0;
            all.querySelector('input').checked = shown().length > 0 && shown().every((box) => box.checked);
        };
        all.hidden = false;
        all.querySelector('input').addEventListener('change', (event) => {
            shown().forEach((box) => {
                box.checked = event.target.checked;
            });
            update();
        });
        document.addEventListener('change', (event) => {
            if (event.target instanceof HTMLInputElement && event.target.getAttribute('form') === form.id) {
                update();
            }
        });
        update();
    };
    const watchPending = (form) => {
        const update = () => form.toggleAttribute('data-pending', [...form.elements].some(changed));
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();
    };

    // Subscription: the code goes with the Stripe key, to add it, replace it or remove it. The browser asks for it before the
    // page leaves: a key typed is never lost for want of a code.
    const watchKey = (form) => {
        const key = form.querySelector('[name="settings[STRIPE_SECRET_KEY]"]');
        const code = form.querySelector('[name="code"]');
        form.addEventListener('click', ({ target }) => {
            const button = target.closest('button[type="submit"]');
            if (button) {
                code.required = button.name === 'remove_stripe_key' || key.value !== '';
            }
        });
    };

    const TIMEOUT = 8000;

    // "v3.14.0" or "3.14.0" -> [3, 14, 0]; null for anything else.
    const parse = (version) => {
        const match = /^v?(\d+)\.(\d+)\.(\d+)$/.exec(String(version).trim());
        return match ? match.slice(1).map(Number) : null;
    };

    // Negative, zero or positive, like a sort function.
    const compare = (a, b) => a[0] - b[0] || a[1] - b[1] || a[2] - b[2];

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.settings-group form[action], form.settings-group').forEach(watchPending);
        document.querySelectorAll('form:has([name="settings[STRIPE_SECRET_KEY]"])').forEach(watchKey);
        const bulk = document.getElementById('bulk-users');
        if (bulk) {
            watchBulk(bulk);
        }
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
    // Pure part, exposed for the unit tests (tests/js/admin.test.mjs).
    window.PatrimeterAdmin = { changed, watchPending, watchBulk, watchKey };
})();
