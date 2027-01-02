import { afterEach, beforeAll, expect, test, vi } from 'vitest';

beforeAll(async () => {
    await import('../../assets/js/admin.js');
});
afterEach(() => {
    vi.unstubAllGlobals();
    document.body.replaceChildren();
});

test.each([
    ['v3.13.0', 'ahead'],
    ['v3.14.0', 'upToDate'],
    ['v3.14.1', 'outdated'],
    ['invalid', 'unknown'],
])('compares the installed preview with %s', async (tag, state) => {
    const url = `https://github.com/example/project/releases/tag/${tag}`;
    vi.stubGlobal('fetch', async () => ({ ok: true, json: async () => ({ tag_name: tag, html_url: url }) }));
    const output = document.createElement('span');
    output.dataset.versionCheck = '/latest';
    output.dataset.currentVersion = '3.14.0';
    output.dataset[state] = state === 'unknown' ? 'Version inconnue' : 'Version stable %version% (GitHub)';
    document.body.append(output);
    document.dispatchEvent(new Event('DOMContentLoaded'));
    await vi.waitFor(() => expect(output.dataset.state).toBe(state));
    const link = output.querySelector('a');
    if (state === 'unknown') {
        expect(link).toBeNull();
    } else {
        expect(link.href).toBe(url);
        expect(link.textContent).toBe(tag.slice(1));
        expect(output.textContent).toBe(`Version stable ${tag.slice(1)} (GitHub)`);
    }
});

test.each([undefined, 'https://unexpected.example/release'])(
    'shows plain version text for an untrusted release URL',
    async (url) => {
        vi.stubGlobal('fetch', async () => ({ ok: true, json: async () => ({ tag_name: 'v3.14.0', html_url: url }) }));
        document.body.innerHTML =
            '<span data-version-check="/latest" data-current-version="3.14.0" data-up-to-date="Stable %version%"></span>';
        document.dispatchEvent(new Event('DOMContentLoaded'));
        await vi.waitFor(() => expect(document.body.textContent).toBe('Stable 3.14.0'));
        expect(document.querySelector('a')).toBeNull();
    },
);

test('a settings group with a change not saved yet says so, and stops when the change is undone', () => {
    document.body.innerHTML = `<form><input type="hidden" name="group" value="display">
        <input type="checkbox" name="a" value="1" checked><input type="text" name="b" value="x">
        <select name="c"><option value="1" selected>1</option><option value="2">2</option></select></form>`;
    const form = document.querySelector('form');
    window.PatrimeterAdmin.watchPending(form);
    expect(form.hasAttribute('data-pending')).toBe(false);
    form.elements.a.checked = false;
    form.dispatchEvent(new Event('change'));
    expect(form.hasAttribute('data-pending')).toBe(true);
    form.elements.a.checked = true;
    form.elements.b.value = 'y';
    form.dispatchEvent(new Event('input'));
    expect(form.hasAttribute('data-pending')).toBe(true);
    form.elements.b.value = 'x';
    form.elements.c.value = '2';
    form.dispatchEvent(new Event('change'));
    expect(form.hasAttribute('data-pending')).toBe(true);
    form.elements.c.value = '1';
    form.dispatchEvent(new Event('change'));
    expect(form.hasAttribute('data-pending')).toBe(false);
});

test('the action on the accounts ticked counts them, and "Tout cocher" ticks the rows shown only', () => {
    document.body.innerHTML = `<form id="bulk-users"><label data-select-all hidden><input type="checkbox">Tout cocher</label>
        <button type="submit">Appliquer</button></form>
        <table><tbody><tr><th><input type="checkbox" name="ids[]" value="a" form="bulk-users"></th></tr>
        <tr><th><input type="checkbox" name="ids[]" value="b" form="bulk-users"></th></tr>
        <tr hidden><th><input type="checkbox" name="ids[]" value="c" form="bulk-users"></th></tr></tbody></table>`;
    const form = document.getElementById('bulk-users');
    window.PatrimeterAdmin.watchBulk(form);
    const submit = form.querySelector('button');
    const all = form.querySelector('[data-select-all]');
    expect(all.hidden).toBe(false);
    expect([submit.textContent, submit.disabled]).toEqual(['Appliquer', true]);

    const [a, b, c] = document.querySelectorAll('input[name="ids[]"]');
    a.checked = true;
    a.dispatchEvent(new Event('change', { bubbles: true }));
    expect([submit.textContent, submit.disabled]).toEqual(['Appliquer (1)', false]);

    all.querySelector('input').checked = true;
    all.querySelector('input').dispatchEvent(new Event('change'));
    expect([a.checked, b.checked, c.checked]).toEqual([true, true, false]);
    expect(submit.textContent).toBe('Appliquer (2)');
});

test('the code is asked for with the Stripe key only, before the page leaves', () => {
    document.body.innerHTML = `<form><input type="password" name="settings[STRIPE_SECRET_KEY]"><input name="code">
        <button type="submit">Save the key</button><button type="submit" name="remove_stripe_key" value="1">Remove</button></form>`;
    const form = document.querySelector('form');
    const [save, remove] = form.querySelectorAll('button');
    form.addEventListener('submit', (event) => event.preventDefault());
    window.PatrimeterAdmin.watchKey(form);
    save.click();
    expect(form.elements.code.required).toBe(false);
    form.querySelector('[type="password"]').value = 'rk_test_1';
    save.click();
    expect(form.elements.code.required).toBe(true);
    form.querySelector('[type="password"]').value = '';
    remove.click();
    expect(form.elements.code.required).toBe(true);
    save.click();
    expect(form.elements.code.required).toBe(false);
});
