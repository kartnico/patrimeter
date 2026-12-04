/* Sort and filter the rendered rows without sending searches to the server. */
(() => {
    'use strict';

    const table = document.querySelector('[data-admin-table]');
    if (!table) return;

    const headers = [...table.tHead.rows[0].cells].filter((header) => header.querySelector('[data-sort]'));
    const inputs = headers.map((header) => header.querySelector('input'));
    const body = table.tBodies[0];
    const rows = [...body.rows];
    const locale = document.documentElement.lang || 'fr';
    const collator = new Intl.Collator(locale, { numeric: true, sensitivity: 'base' });
    const normalize = (text) => text.toLocaleLowerCase(locale).normalize('NFD').replace(/\p{M}/gu, '').trim();
    const entries = rows.map((row) => {
        const cells = headers.map((header) => row.cells[header.cellIndex]);
        const values = cells.map((cell) => (cell.querySelector('[data-value]') ?? cell).textContent.trim());
        const sort = cells.map((cell, i) => cell.querySelector('time')?.dateTime ?? values[i]);
        return { row, sort, search: values.map((value, i) => normalize(`${value} ${sort[i]}`)) };
    });
    const empty = document.querySelector('[data-table-empty]');
    const filter = () => {
        const terms = inputs.map((input) => normalize(input.value));
        let visible = 0;
        for (const entry of entries) {
            entry.row.hidden = !terms.every((term, i) => entry.search[i].includes(term));
            if (!entry.row.hidden) visible++;
        }
        empty.hidden = visible !== 0;
    };

    headers.forEach((header, index) => {
        const button = header.querySelector('[data-sort]');
        header.querySelector('[data-heading]').hidden = true;
        const field = header.querySelector('[data-filter]');
        const toggle = header.querySelector('[data-filter-toggle]');
        if (toggle) {
            toggle.hidden = false;
            const close = () => {
                field.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
                inputs[index].value = '';
                filter();
                toggle.focus();
            };
            toggle.addEventListener('click', () => {
                if (!field.hidden) return close();
                field.hidden = false;
                toggle.setAttribute('aria-expanded', 'true');
                inputs[index].focus();
            });
            inputs[index].addEventListener('keydown', (event) => {
                if (event.key === 'Escape') close();
            });
        } else {
            field.hidden = false;
        }
        button.hidden = false;
        if (header.getAttribute('aria-sort') === 'descending') button.querySelector('[data-arrow]').textContent = '↓';
        inputs[index].addEventListener('input', filter);
        button.addEventListener('click', () => {
            const ascending = header.getAttribute('aria-sort') !== 'ascending';
            for (const other of headers) {
                other.removeAttribute('aria-sort');
                other.querySelector('[data-arrow]').textContent = '↕';
            }
            header.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
            button.querySelector('[data-arrow]').textContent = ascending ? '↑' : '↓';
            const sorted = [...entries].sort(
                (a, b) => collator.compare(a.sort[index], b.sort[index]) * (ascending ? 1 : -1),
            );
            body.append(...sorted.map((entry) => entry.row));
        });
    });
})();
