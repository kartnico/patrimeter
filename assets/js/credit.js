/* Patrimeter — chart of the net worth while a credit runs (Chart.js 4, copied into the repository). */
'use strict';

{
    // #rrggbb colours only (defined in app.css).
    const withAlpha = (color, alpha) => {
        const m = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(color);
        return m
            ? `rgba(${Number.parseInt(m[1], 16)}, ${Number.parseInt(m[2], 16)}, ${Number.parseInt(m[3], 16)}, ${alpha})`
            : color;
    };

    /**
     * Datasets of the chart, amounts in euros (the server, CreditChart, gives them in cents): with the purchase (solid
     * line, the gap to the line without it shaded: what the purchase costs, or brings), without it (dots), the capital
     * still owed (dashes) and the value of the thing when it is given (dashes and dots). The lines differ by their
     * style, not only by their colour.
     */
    const creditDatasets = (data, colors) => {
        const line = (key, dash, width) => ({
            key,
            label: data.names[key],
            data: data[key].map((cents) => (cents === null ? null : cents / 100)),
            color: colors[key],
            borderDash: dash,
            borderWidth: width,
            pointRadius: 3,
            pointHoverRadius: 6,
            fill: false,
        });

        return light(
            [
                { ...line('wealth', [], 3), fill: { target: 1, above: colors.gain, below: colors.cost } },
                line('without', [2, 5], 2.5),
                line('owed', [10, 6], 2),
                ...(data.value ? [line('value', [12, 4, 2, 4], 2)] : []),
            ],
            [],
        );
    };

    /** While the legend lights up some lines (their keys), the others fade. */
    const light = (datasets, keys) => {
        datasets.forEach((dataset) => {
            dataset.borderColor =
                keys.length > 0 && !keys.includes(dataset.key) ? withAlpha(dataset.color, 0.25) : dataset.color;
            dataset.backgroundColor = dataset.borderColor;
        });
        return datasets;
    };

    const renderCreditChart = (canvas, data) => {
        const css = getComputedStyle(document.documentElement);
        const cssVar = (name) => css.getPropertyValue(name).trim();
        const locale = data.locale === 'en' ? 'en-GB' : 'fr-FR';
        const colon = data.locale === 'en' ? ':' : ' :';
        const currency = new Intl.NumberFormat(locale, {
            style: 'currency',
            currency: 'EUR',
            maximumFractionDigits: 0,
        });
        const compact = new Intl.NumberFormat(locale, { notation: 'compact', maximumFractionDigits: 1 });
        // "€300k", "300 k€", "0 €": as the charts drawn by the server write them (Money::formatShort).
        const short = (value) => {
            const amount = compact.format(value);
            return data.locale === 'en' ? `€${amount}` : amount + (/\p{L}$/u.test(amount) ? '€' : '\u00a0€');
        };
        const muted = cssVar('--muted');
        const text = cssVar('--text');
        const colors = {
            wealth: cssVar('--grp-savings'),
            without: cssVar('--grp-available'),
            owed: cssVar('--grp-wants'),
            value: cssVar('--grp-needs'),
        };
        colors.cost = withAlpha(colors.owed, 0.18);
        colors.gain = withAlpha(colors.wealth, 0.18);

        return new window.Chart(canvas, {
            type: 'line',
            data: { labels: data.labels, datasets: creditDatasets(data, colors) },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 400 },
                locale,
                // The figures of a whole year under the pointer or the finger, wherever it stands on the height.
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: {
                        ticks: { color: muted, maxRotation: 0, autoSkip: true, autoSkipPadding: 12 },
                        grid: { display: false },
                        border: { color: cssVar('--border') },
                    },
                    y: {
                        ticks: {
                            color: muted,
                            maxTicksLimit: 6,
                            callback: short,
                        },
                        grid: { color: cssVar('--border') },
                        border: { display: false },
                    },
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: cssVar('--surface'),
                        titleColor: text,
                        bodyColor: text,
                        footerColor: text,
                        borderColor: cssVar('--border'),
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 8,
                        usePointStyle: true,
                        filter: (item) => item.raw !== null,
                        callbacks: {
                            title: (items) => (items.length ? data.titles[items[0].dataIndex] : ''),
                            label: (item) => ` ${item.dataset.label}${colon} ${currency.format(item.parsed.y)}`,
                            // The gap between the two net worths: what the purchase has cost so far, or brought.
                            footer: (items) => {
                                const index = items.length ? items[0].dataIndex : 0;
                                const gap = data.without[index] - data.wealth[index];
                                return gap === 0
                                    ? ''
                                    : `${data.names[gap > 0 ? 'cost' : 'gain']}${colon} ${currency.format(Math.abs(gap) / 100)}`;
                            },
                        },
                    },
                },
            },
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        const canvas = document.querySelector('canvas[data-credit-chart]');
        if (!canvas || typeof window.Chart === 'undefined') {
            return;
        }
        const data = JSON.parse(canvas.dataset.creditChart);
        let chart = renderCreditChart(canvas, data);
        // The legend lights up its lines as on the other charts (app.js initHighlights marks its keys).
        const card = canvas.closest('[data-highlight]');
        if (card) {
            let shown = '';
            new MutationObserver(() => {
                const keys = [...card.querySelectorAll('.chart-key.is-highlighted')].map((key) => key.dataset.part);
                if (keys.join() !== shown) {
                    shown = keys.join();
                    light(chart.data.datasets, keys);
                    chart.update('none');
                }
            }).observe(card, { subtree: true, attributes: true, attributeFilter: ['class'] });
        }
        // The colours come from the theme shown: redrawn when the user switches theme (event sent by app.js).
        document.addEventListener('patrimeter:themechange', () => {
            chart.destroy();
            chart = renderCreditChart(canvas, data);
        });
    });

    // Pure part, exposed for the unit tests (tests/js/credit.test.mjs).
    window.PatrimeterCredit = { creditDatasets, light };
}
