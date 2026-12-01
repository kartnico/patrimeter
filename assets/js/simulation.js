/* Patrimeter — Simulation page: the results follow the sliders (progressive enhancement, no dependency). */
'use strict';

/**
 * Text of a slider's value, in the language of the page: an amount in euros, a number of months ("aucune" for a
 * second period of 0 months), or a percentage. The words come from the form: data-none-label, and data-months-label,
 * a translation with its singular and plural forms ("%months% month|%months% months").
 */
const formatValue = (name, value, labels, lang) => {
    const number = Number(value);
    if (name === 'duree' || name === 'duree2') {
        if (number === 0) {
            return labels.none;
        }
        const [one, other = one] = labels.months.split('|');
        const form = new Intl.PluralRules(lang).select(number) === 'one' ? one : other;

        return form.replace('%months%', String(number));
    }
    if (name === 'envies') {
        return new Intl.NumberFormat(lang, { style: 'percent', maximumFractionDigits: 0 }).format(number / 100);
    }

    return new Intl.NumberFormat(lang, { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 }).format(number);
};

/** Calls fn once the calls have stopped for `wait` milliseconds: one request when the slider stops, not fifty. */
const debounce = (fn, wait) => {
    let timer;

    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), wait);
    };
};

/** Months left to the second period: the two together stay within the 36 months of the projection. */
const secondPeriodMax = (firstMonths) => Math.max(0, 36 - Number(firstMonths));

{
    document.addEventListener('DOMContentLoaded', () => {
        const form = document.querySelector('[data-simulation-form]');
        const results = document.querySelector('[data-simulation-results]');
        if (!form || !results) {
            return;
        }
        const status = document.querySelector('[data-simulation-status]');
        const save = document.getElementById('scenario-save');
        const lang = document.documentElement.lang || 'fr';
        const labels = { months: form.dataset.monthsLabel, none: form.dataset.noneLabel };

        // The results follow the settings: the button that sends them is only needed without JavaScript.
        form.querySelector('[data-simulation-submit]').hidden = true;
        // On a computer, the settings stay open beside the results.
        const editor = form.closest('[data-simulation-editor]');
        if (editor && window.matchMedia('(min-width: 1024px)').matches) {
            editor.open = true;
        }

        const showValue = (input) => {
            const text = formatValue(input.name, input.value, labels, lang);
            input.setAttribute('aria-valuetext', text);
            const output = document.getElementById(input.dataset.simOutput);
            if (output) {
                output.textContent = text;
            }
        };

        let pending = null;
        const refresh = async () => {
            const query = new URLSearchParams(new FormData(form)).toString();
            pending?.abort();
            pending = new AbortController();
            results.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(`${form.dataset.resultsUrl}?${query}`, {
                    headers: { Accept: 'text/html' },
                    credentials: 'same-origin',
                    signal: pending.signal,
                });
                // Session ended or data locked: the server sent its sign-in or unlock page; go there.
                if (response.redirected || !response.ok) {
                    window.location.assign(`${form.getAttribute('action')}?${query}`);
                    return;
                }
                results.innerHTML = await response.text();
                window.history.replaceState(null, '', `${form.getAttribute('action')}?${query}`);
                const title = results.querySelector('#sim-outlook-title');
                if (status && title) {
                    status.textContent = title.textContent.trim();
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    form.submit();
                }
            } finally {
                results.removeAttribute('aria-busy');
            }
        };
        const refreshSoon = debounce(refresh, 250);

        form.addEventListener('input', (event) => {
            const input = event.target;
            if (input.type === 'range') {
                showValue(input);
            }
            if (input.name === 'duree') {
                const second = form.elements.namedItem('duree2');
                second.max = String(secondPeriodMax(input.value));
                showValue(second);
            }
            refreshSoon();
        });
        // Enter in the form: the results now, without leaving the page.
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            // refresh() handles its own failures (it falls back to sending the form): nothing to wait for.
            void refresh();
        });
        // What is saved is what the sliders show, even if the last results are still on their way.
        save?.addEventListener('submit', () => {
            const data = new FormData(form);
            document.querySelectorAll('input[type="hidden"][form="scenario-save"]').forEach((hidden) => {
                const values = data.getAll(hidden.name);
                if (values.length > 0) {
                    hidden.value = values[values.length - 1];
                }
            });
        });
    });
}

// Pure part, exposed for the unit tests (tests/js/simulation.test.mjs).
window.PatrimeterSimulation = { formatValue, debounce, secondPeriodMax };
