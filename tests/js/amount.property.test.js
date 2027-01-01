// Property-based tests (fast-check) of the amounts of the monthly entry in assets/js/app.js: whatever the amount
// typed, the field keeps exactly that amount once formatted, formatting it again changes nothing, and the level total
// shows it; whatever the text typed, the page says whether it can read it, and the total follows. A ".js" file, which is
// where OpenSSF Scorecard looks for this kind of test.
import fc from 'fast-check';
import { beforeAll, expect, test } from 'vitest';

beforeAll(async () => {
    Element.prototype.scrollIntoView = () => {};
    await import('../../assets/js/app.js');
});

// Amount of a field: in French, thin and non-breaking spaces between thousands and a comma for the cents; in English,
// commas and a point; "−" for a minus.
const cents = (text, lang = 'fr') => {
    const plain = text.replace(/[\s€]/g, '').replace('\u2212', '-');
    return Math.round(Number(lang === 'en' ? plain.replaceAll(',', '') : plain.replace(',', '.')) * 100);
};
const total = () => document.querySelector('[data-level-total]').textContent;

function entryWith(initial, lang = 'fr') {
    document.documentElement.lang = lang;
    document.body.innerHTML = `<form data-entry-form data-diff-label="%amount% vs oct." data-invalid-label="Montant illisible">
        <section data-entry-level><table><tbody>
            <tr class="entry-row is-carried" data-entry-row data-share="1000000" data-liability="0" data-previous="">
                <th></th>
                <td><input id="amount" name="amounts[1]" value="${initial}" data-initial="${initial}"><span data-entry-diff></span></td>
            </tr>
        </tbody><tfoot><tr><td data-level-total></td></tr></tfoot></table></section>
        <strong data-entry-net></strong><button type="submit">Valider</button>
    </form>`;
    document.dispatchEvent(new Event('DOMContentLoaded'));
    return document.getElementById('amount');
}

function type(field, text) {
    field.value = text;
    field.dispatchEvent(new Event('input'));
    field.dispatchEvent(new Event('blur'));
}

test.each([
    ['fr', ','],
    ['en', '.'],
])('any amount typed is kept exactly, and formatting it again changes nothing (%s)', (lang, mark) => {
    fc.assert(
        fc.property(fc.integer({ min: -9_999_999_999, max: 9_999_999_999 }), (amount) => {
            const field = entryWith(`0${mark}00`, lang);
            const typed = `${amount < 0 ? '-' : ''}${Math.trunc(Math.abs(amount) / 100)}${mark}${String(Math.abs(amount) % 100).padStart(2, '0')}`;

            type(field, typed);
            const formatted = field.value;
            expect(cents(formatted, lang)).toBe(amount);

            type(field, formatted);
            expect(field.value).toBe(formatted);
            expect(cents(total(), lang)).toBe(amount);
        }),
        { numRuns: 200 },
    );
});

// Any text at all, then texts made of what an amount is made of: the second ones go further into the reading.
const text = fc.oneof(
    fc.string({ unit: 'binary', maxLength: 40 }),
    fc.string({ unit: fc.constantFrom(...'0123456789.,-+\u2212€ \u00a0\u202f'), maxLength: 20 }),
);

test.each(['fr', 'en'])(
    'any text typed is either an amount, kept as it is read, or said to be unreadable (%s)',
    (lang) => {
        fc.assert(
            fc.property(text, (typed) => {
                const field = entryWith(lang === 'en' ? '0.00' : '0,00', lang);

                type(field, typed);
                const unreadable = document.querySelector('[data-entry-diff]').textContent === 'Montant illisible';
                const read = cents(total(), lang);
                expect(Number.isSafeInteger(read)).toBe(true);
                if (unreadable) {
                    expect(read).toBe(0);
                    expect(field.value).toBe(typed.replace(/[\r\n]/g, ''));
                } else if (field.value.trim() !== '') {
                    expect(cents(field.value, lang)).toBe(read);
                }

                const shown = field.value;
                type(field, shown);
                expect(field.value).toBe(shown);
                expect(cents(total(), lang)).toBe(read);
            }),
            { numRuns: 1000 },
        );
    },
);
