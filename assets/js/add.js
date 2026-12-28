/*
 * Patrimeter — adding an account, a loan or a property: search among the types, name taken from the type chosen, lines of
 * the loans of a property. Progressive enhancement: without it, the tiles and the forms are enough.
 */
'use strict';

/** Text without case nor accents, to compare what is typed with the words of a type. */
const plain = (text) =>
    text
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();

/**
 * Rank of a type for the words typed, all of them found in its label or its other words: 0 when its label starts with
 * them, 1 when its label holds them, 2 otherwise; -1 when one of them is missing.
 */
const rankOf = (typed, label, words) => {
    const parts = typed.split(/\s+/);
    if (!parts.every((part) => `${label} ${words}`.includes(part))) {
        return -1;
    }
    if (label.startsWith(typed)) {
        return 0;
    }

    return parts.every((part) => label.includes(part)) ? 1 : 2;
};

{
    /** Types shown at most: beyond, a few more letters say more than a long list. */
    const SHOWN = 8;

    const initSearch = (search) => {
        const input = search.querySelector('input');
        const status = search.querySelector('[role="status"]');
        const results = search.querySelector('[data-kind-results]');
        const tiles = document.querySelector('[data-kinds]');
        const types = [...results.children].map((item) => {
            const link = item.querySelector('a');

            return { item, link, label: plain(link.textContent), words: plain(link.dataset.words) };
        });
        search.hidden = false;

        const update = () => {
            const typed = plain(input.value);
            const found = types
                .map((type) => ({ ...type, rank: typed === '' ? -1 : rankOf(typed, type.label, type.words) }))
                .filter(({ rank }) => rank >= 0)
                .sort((a, b) => a.rank - b.rank)
                .slice(0, SHOWN);
            types.forEach(({ item }) => {
                item.hidden = true;
            });
            found.forEach(({ item }) => {
                item.hidden = false;
                results.append(item);
            });
            results.hidden = found.length === 0;
            tiles.hidden = found.length > 0;
            status.textContent = typed === '' ? '' : found.length === 0 ? status.dataset.none : status.dataset.found;
        };
        input.addEventListener('input', update);
        input.addEventListener('keydown', (event) => {
            const first = results.querySelector('li:not([hidden]) a');
            if (event.key === 'Enter') {
                event.preventDefault();
                first?.click();
            } else if (event.key === 'ArrowDown' && first) {
                event.preventDefault();
                first.focus();
            }
        });
        // Coming back to the page, the browser may have kept what was typed.
        update();
    };

    const initForm = (form) => {
        // The field left empty shows the name that the type will give.
        const name = form.querySelector('[data-add-name]');
        const follow = () => {
            const type = form.querySelector('input[name="type_id"]:checked');
            if (type) {
                name.placeholder = type.dataset.name;
            }
        };
        form.addEventListener('change', follow);
        follow();

        const rows = form.querySelector('[data-loan-rows]');
        const add = form.querySelector('[data-loan-add]');
        if (!rows || !add) {
            return;
        }
        // One loan to start with, instead of the lines meant for a page without script.
        form.querySelector('[data-loan-hint]')?.remove();
        [...rows.querySelectorAll('[data-loan-row]')].slice(1).forEach((row) => {
            if ([...row.querySelectorAll('input')].every((input) => input.value === '')) {
                row.remove();
            }
        });
        // How a loan counts only matters for a property held in part.
        const share = form.querySelector('[name="share"]');
        const showModes = () => {
            const whole = /^100([.,]0*)?$/.test(share.value.trim());
            rows.querySelectorAll('[data-loan-mode]').forEach((mode) => {
                mode.hidden = whole;
            });
        };
        share.addEventListener('input', showModes);
        showModes();

        add.hidden = false;
        add.addEventListener('click', () => {
            const index = rows.querySelectorAll('[data-loan-row]').length;
            const row = rows.querySelector('[data-loan-row]').cloneNode(true);
            row.querySelector('[data-loan-number]').textContent = String(index + 1);
            row.querySelector('.field-error')?.remove();
            row.querySelectorAll('input, select, label').forEach((element) => {
                ['id', 'for'].forEach((attribute) => {
                    if (element.hasAttribute(attribute)) {
                        element.setAttribute(
                            attribute,
                            element.getAttribute(attribute).replace(/(?<!\d)\d+$/, String(index)),
                        );
                    }
                });
                if (element.name) {
                    element.name = element.name.replace(/\[\d+\]/, `[${index}]`);
                }
                if (element.tagName === 'INPUT') {
                    element.value = '';
                }
                if (element.tagName === 'SELECT') {
                    element.selectedIndex = 0;
                }
            });
            rows.append(row);
            row.querySelector('input').focus();
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-kind-search]').forEach(initSearch);
        document.querySelectorAll('[data-add-form]').forEach(initForm);
    });
}
