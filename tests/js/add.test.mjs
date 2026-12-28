// Adding an account, a loan or a property (assets/js/add.js) in a simulated DOM: search among the types, name taken from
// the type, loans of a property.
import { beforeAll, describe, expect, test } from 'vitest';

beforeAll(async () => {
    await import('../../assets/js/add.js');
});

const find = (selector) => document.querySelector(selector);
const start = (html) => {
    document.body.innerHTML = html;
    document.dispatchEvent(new Event('DOMContentLoaded'));
};

describe('search among the types', () => {
    const types = [
        ['Compte courant', 'compte joint banque', 'courant'],
        ['Livret A', 'Livret LDDS LEP', 'livret_a'],
        ['Livret bancaire / compte à terme', 'Livret super livret CAT épargne', 'livret_bancaire'],
        ['Épargne salariale (PEE, PERCO)', 'Retraite participation', 'epargne_salariale'],
        ['Location nue', 'Bien immobilier maison appartement', 'location_nue'],
    ];
    const page = () =>
        start(`<div data-kind-search hidden><input type="search"><p role="status" data-none="Aucun" data-found="Entrée"></p>
            <ul data-kind-results hidden>${types.map(([label, words, code]) => `<li hidden><a href="/comptes/nouveau?type=${code}" data-words="${words}">${label}</a></li>`).join('')}</ul></div>
            <ul data-kinds><li>Livret</li></ul>`);
    const type = (text) => {
        find('input').value = text;
        find('input').dispatchEvent(new Event('input', { bubbles: true }));

        return [...document.querySelectorAll('[data-kind-results] li:not([hidden])')].map((item) => item.textContent);
    };

    test('shown by the script, with the tiles until something is typed', () => {
        page();
        expect(find('[data-kind-search]').hidden).toBe(false);
        expect(find('[data-kind-results]').hidden).toBe(true);
        expect(find('[data-kinds]').hidden).toBe(false);
    });

    test('by the label first, then by the other words, without case nor accents', () => {
        page();
        expect(type('livret')).toEqual(['Livret A', 'Livret bancaire / compte à terme']);
        expect(type('EPARGNE')).toEqual(['Épargne salariale (PEE, PERCO)', 'Livret bancaire / compte à terme']);
        expect(type('perco')).toEqual(['Épargne salariale (PEE, PERCO)']);
        expect(type('appartement nue')).toEqual(['Location nue']);
        expect(find('[data-kinds]').hidden).toBe(true);
        expect(find('[role="status"]').textContent).toBe('Entrée');
    });

    test('nothing found: the tiles come back, and it is said', () => {
        page();
        expect(type('zzz')).toEqual([]);
        expect(find('[role="status"]').textContent).toBe('Aucun');
        expect(find('[data-kinds]').hidden).toBe(false);
        type('');
        expect(find('[role="status"]').textContent).toBe('');
    });

    test('Enter opens the first suggestion, the down arrow reaches it', () => {
        page();
        const opened = [];
        find('[data-kind-results]').addEventListener('click', (event) => {
            event.preventDefault();
            opened.push(event.target.getAttribute('href'));
        });
        type('livret');
        const press = (key) => find('input').dispatchEvent(new KeyboardEvent('keydown', { key, cancelable: true }));
        press('Enter');
        expect(opened).toEqual(['/comptes/nouveau?type=livret_a']);
        press('ArrowDown');
        expect(document.activeElement.textContent).toBe('Livret A');
    });
});

describe('short forms', () => {
    const loan = (
        index,
        { name = '', amount = '' } = {},
    ) => `<fieldset data-loan-row><legend>Crédit <span data-loan-number>${index + 1}</span></legend>
        <label for="loan-amount-${index}">Capital</label><input id="loan-amount-${index}" name="loans[${index}][amount]" value="${amount}">
        <input id="loan-name-${index}" name="loans[${index}][name]" value="${name}">
        <div data-loan-mode><select id="loan-mode-${index}" name="loans[${index}][mode]"><option value="prorata">Le total</option><option value="own">Ma part</option></select></div>
        <p class="field-error">Montant invalide</p></fieldset>`;
    const form = (rows, share = '100') =>
        start(`<form data-add-form><input type="radio" name="type_id" value="4" data-name="Livret A"><input type="radio" name="type_id" value="5" data-name="LDDS">
            <input data-add-name name="name"><input name="share" value="${share}">
            <div data-loan-rows>${rows.join('')}</div><button type="button" data-loan-add hidden>Ajouter un crédit</button></form>`);

    test('an empty name shows the one of the type chosen', () => {
        start(
            '<form data-add-form><input type="radio" name="type_id" value="4" data-name="Livret A"><input data-add-name></form>',
        );
        expect(find('[data-add-name]').placeholder).toBe('');
        find('[name="type_id"]').click();
        expect(find('[data-add-name]').placeholder).toBe('Livret A');
    });

    test('one line of loan to start with, those filled in kept', () => {
        form([loan(0), loan(1), loan(2)]);
        expect(document.querySelectorAll('[data-loan-row]')).toHaveLength(1);
        form([loan(0, { amount: '100' }), loan(1, { amount: '200' }), loan(2)]);
        expect(document.querySelectorAll('[data-loan-row]')).toHaveLength(2);
    });

    test('another loan is an empty line of its own', () => {
        form([loan(0, { name: 'Prêt', amount: '100' })]);
        find('[data-loan-add]').click();
        const row = document.querySelectorAll('[data-loan-row]')[1];
        expect(row.querySelector('[data-loan-number]').textContent).toBe('2');
        expect([...row.querySelectorAll('input')].map((input) => [input.id, input.name, input.value])).toEqual([
            ['loan-amount-1', 'loans[1][amount]', ''],
            ['loan-name-1', 'loans[1][name]', ''],
        ]);
        expect(row.querySelector('label').htmlFor).toBe('loan-amount-1');
        expect(row.querySelector('.field-error')).toBeNull();
        expect(document.activeElement.id).toBe('loan-amount-1');
    });

    test('how a loan counts is only asked for a property held in part', () => {
        form([loan(0)]);
        const mode = find('[data-loan-mode]');
        expect(mode.hidden).toBe(true);
        const share = find('[name="share"]');
        share.value = '50';
        share.dispatchEvent(new Event('input', { bubbles: true }));
        expect(mode.hidden).toBe(false);
        share.value = '100,0';
        share.dispatchEvent(new Event('input', { bubbles: true }));
        expect(mode.hidden).toBe(true);
    });
});
