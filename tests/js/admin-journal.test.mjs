import { beforeEach, expect, test, vi } from 'vitest';

beforeEach(async () => {
    document.body.innerHTML = `<table data-admin-table><thead><tr>${['Date', 'Action', 'Objet', 'IP'].map((label, i) => `<th ${i === 0 ? 'aria-sort="descending"' : ''}><span data-heading>${label}</span><button data-sort hidden><span data-arrow></span></button><label data-filter hidden><input></label></th>`).join('')}</tr></thead><tbody>
    <tr><td><time datetime="2026-12-01T00:00:00Z">01/12/2026</time></td><td>Réglage modifié</td><td>API</td><td>10.0.0.10</td></tr>
    <tr><td><time datetime="2026-11-30T00:00:00Z">30/11/2026</time></td><td>Réglage modifié</td><td>SMTP</td><td>10.0.0.2</td></tr></tbody></table><p data-table-empty hidden></p>`;
    vi.resetModules();
    await import('../../assets/js/admin-table.js');
});

test('sorts timestamps chronologically and IP octets numerically in both directions', () => {
    const buttons = document.querySelectorAll('[data-sort]');
    const first = () => document.querySelector('tbody tr').textContent;
    buttons[0].click();
    expect(first()).toContain('30/11');
    buttons[0].click();
    expect(first()).toContain('01/12');
    buttons[3].click();
    expect(first()).toContain('10.0.0.2');
    expect(document.querySelector('th[aria-sort]').cellIndex).toBe(3);
});

test('combines filters, reports no matches, and restores results when a filter is cleared', () => {
    const inputs = document.querySelectorAll('input');
    const filter = (index, value) => {
        inputs[index].value = value;
        inputs[index].dispatchEvent(new Event('input'));
    };
    filter(0, '2026-11');
    filter(1, 'REGLAGE');
    filter(2, 'smtp');
    expect(document.querySelectorAll('tbody tr:not([hidden])')).toHaveLength(1);
    filter(3, '.10');
    expect(document.querySelector('[data-table-empty]').hidden).toBe(false);
    filter(3, '');
    expect(document.querySelector('[data-table-empty]').hidden).toBe(true);
    expect(document.querySelector('tbody tr:not([hidden])').textContent).toContain('SMTP');
});

test('account filters search values without mobile headings and closing one restores focus and results', async () => {
    document.body.innerHTML = `<table data-admin-table><thead><tr><th><span data-heading>État</span>
        <button data-sort><span data-arrow></span></button><button data-filter-toggle hidden></button>
        <label data-filter hidden><input></label></th><th>Actions</th></tr></thead><tbody>
        <tr><td>État<span data-value>à activer</span></td><td>—</td></tr></tbody></table><p data-table-empty hidden></p>`;
    vi.resetModules();
    await import('../../assets/js/admin-table.js');
    const toggle = document.querySelector('[data-filter-toggle]');
    const input = document.querySelector('input');
    toggle.click();
    expect(document.activeElement).toBe(input);
    input.value = 'etat';
    input.dispatchEvent(new Event('input'));
    expect(document.querySelector('tbody tr').hidden).toBe(true);
    input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    expect(document.querySelector('tbody tr').hidden).toBe(false);
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
    expect(document.activeElement).toBe(toggle);
});
