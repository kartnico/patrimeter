/* Patrimeter — scenario editors (hard knock, long term): the results follow the sliders (progressive enhancement). */
'use strict';

/**
 * Text of a slider's value, in the language of the page: an amount in euros, a number of months ("aucune" for a
 * second period of 0 months), or a percentage. The words come from the form: data-none-label, and data-months-label,
 * a translation with its singular and plural forms ("%months% month|%months% months"). A slider can name its format
 * (data-sim-format): "rate" (a percentage, "2.5" → 2.5 %), "years" (data-years-label, "%years% years") or "saving"
 * (an amount a month, data-per-month-label, "%amount% / month").
 */
const formatValue = (name, value, labels, lang) => {
    const number = Number(value);
    if (name === 'rate') {
        const options = { style: 'percent', minimumFractionDigits: 1, maximumFractionDigits: 1 };

        return new Intl.NumberFormat(lang, options).format(number / 100);
    }
    if (name === 'years') {
        return labels.years.replace('%years%', String(number));
    }
    if (name === 'saving') {
        const options = { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 };
        const amount = new Intl.NumberFormat(lang, options).format(number);

        return labels.perMonth.replace('%amount%', amount);
    }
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
        const simulate = form.querySelector('[data-simulation-submit]');
        const save = form.querySelector('[data-simulation-save]');
        const name = form.elements.namedItem('nom');
        const lang = document.documentElement.lang || 'fr';
        const labels = {
            months: form.dataset.monthsLabel,
            none: form.dataset.noneLabel,
            years: form.dataset.yearsLabel,
            perMonth: form.dataset.perMonthLabel,
        };

        // The results follow the settings: the button that computes them is only needed without JavaScript.
        simulate.hidden = true;

        const showValue = (input) => {
            const text = formatValue(input.dataset.simFormat ?? input.name, input.value, labels, lang);
            input.setAttribute('aria-valuetext', text);
            const output = document.getElementById(input.dataset.simOutput);
            if (output) {
                output.textContent = text;
            }
        };

        let pending = null;
        // Once the form is on its way (a save, another adult), the results must neither be fetched any more nor send
        // the form a second time, which would replace the page it is going to.
        let leaving = false;
        const leave = () => {
            leaving = true;
            pending?.abort();
        };
        const refresh = async () => {
            if (leaving) {
                return;
            }
            // The settings travel in the body of a POST, never in an address (access logs, history).
            const body = new URLSearchParams(new FormData(form));
            pending?.abort();
            pending = new AbortController();
            results.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(form.dataset.resultsUrl, {
                    method: 'POST',
                    body,
                    headers: { Accept: 'text/html' },
                    credentials: 'same-origin',
                    signal: pending.signal,
                });
                // Session ended or data locked: the server answered with its sign-in or unlock page. Sending the
                // form itself leads there (the firewall runs before the CSRF check).
                if (response.redirected || !response.ok) {
                    leave();
                    form.submit();
                    return;
                }
                results.innerHTML = await response.text();
                const title = results.querySelector('#sim-outlook-title');
                if (status && title) {
                    status.textContent = title.textContent.trim();
                }
            } catch (error) {
                if (error.name !== 'AbortError' && !leaving) {
                    leave();
                    form.submit();
                }
            } finally {
                results.removeAttribute('aria-busy');
            }
        };
        const refreshSoon = debounce(refresh, 250);

        form.addEventListener('input', (event) => {
            const input = event.target;
            // Another adult: other bounds for the sliders and another first name in the texts; the whole page is
            // computed again, with the amounts already chosen.
            if (input.name === 'adulte') {
                leave();
                form.submit();
                return;
            }
            // The name of the scenario changes nothing in the results.
            if (input === name) {
                return;
            }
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
        form.addEventListener('submit', (event) => {
            // A save button sends the form to its own address: what is saved is what the sliders show.
            if (event.submitter && event.submitter !== simulate) {
                leave();
                return;
            }
            event.preventDefault();
            // Enter in the name of the scenario saves it, as its button would.
            if (save && document.activeElement === name) {
                form.requestSubmit(save);
                return;
            }
            // Enter elsewhere: the results now, without leaving the page. refresh() handles its own failures (it
            // falls back to sending the form): nothing to wait for.
            void refresh();
        });
    });
}

// Pure part, exposed for the unit tests (tests/js/simulation.test.mjs).
window.PatrimeterSimulation = { formatValue, debounce, secondPeriodMax };
