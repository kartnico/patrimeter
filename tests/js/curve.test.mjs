// Curve of the net worth (assets/js/curve.js) in a simulated DOM: figures read with the mouse, the finger and the
// keyboard, month to open, and the card replaced when the period or an event of the projection changes.
import { afterEach, beforeAll, describe, expect, test, vi } from 'vitest';

beforeAll(async () => {
    await import('../../assets/js/curve.js');
});

afterEach(() => {
    vi.unstubAllGlobals();
    window.history.replaceState(null, '', '/');
});

const points = [
    [0, 'Janvier 2026', ['100 €', '300 €', '200 €'], [2000, 6000, 4000], '2026-01'],
    [2500, 'Février 2026 · Bien ajouté : Maison', ['110 €', '310 €', '200 €'], [2200, 6200, 4000], '2026-02'],
    [5000, 'Mars 2026', ['120 €', '320 €', '200 €'], [2400, 6400, 4000], '2026-03'],
];
const tomorrow = [10000, "En 2027, en euros d'aujourd'hui", ['500 €', '400 €', '600 €'], [10000, 8000, 9000], null];

function card({ data = points, future = false, period = 'tout' } = {}) {
    const figures = (kind, names) =>
        `<dl data-curve-figures="${kind}"${kind === 'future' ? ' hidden' : ''}>${names.map((name) => `<div><dt>${name}</dt><dd>?</dd></div>`).join('')}</dl>`;

    return `<section id="historique" data-curve>
        <nav class="segmented"><a href="/?mois=2026-03&periode=12#historique"${period === '12' ? ' aria-current="true"' : ''}>1 an</a><a href="/?mois=2026-03&periode=tout#historique"${period === 'tout' ? ' aria-current="true"' : ''}>Tout</a></nav>
        <p><span data-curve-date></span> <a href="/" data-curve-open hidden>Voir ce mois</a></p>
        ${figures('past', ['Net', 'Brut', 'Dettes'])}${future ? figures('future', ['Vous', 'Basses', 'Hautes']) : ''}
        <div data-curve-plot data-label="Mois lu sur la courbe">
            <svg viewBox="0 0 200 100" data-frame="0 200 0 100"><g class="curve-cursor"><line/><circle/><circle/><circle/></g></svg>
        </div>
        <script type="application/json" data-curve-points>${JSON.stringify({ past: 3, points: future ? [...data, tomorrow] : data })}</script>
        ${future ? '<form action="/#historique" data-curve-events><input type="hidden" name="periode" value="demain"><input type="hidden" name="evenements" value="1"><input type="checkbox" name="avec[]" value="0" checked><input type="checkbox" name="avec[]" value="1" checked><button>Appliquer</button></form>' : ''}
    </section>`;
}

function start(options) {
    document.body.innerHTML = card(options);
    // jsdom has no layout: the drawing is 400 px wide, twice its own units.
    Element.prototype.getBoundingClientRect = () => ({ left: 0, width: 400 });
    document.dispatchEvent(new Event('DOMContentLoaded'));
}

const find = (selector) => document.querySelector(selector);
const amounts = (kind = 'past') =>
    [...document.querySelectorAll(`[data-curve-figures="${kind}"] dd`)].map((figure) => figure.textContent);
const point = (type, clientX, { pointerType = 'mouse', buttons = 0 } = {}) => {
    const event = new MouseEvent(type, { bubbles: true, clientX, buttons });
    Object.defineProperty(event, 'pointerType', { value: pointerType });
    find('[data-curve-plot]').dispatchEvent(event);
};

describe('reading the curve', () => {
    test('the month of the page first, without any link to itself', () => {
        start();
        expect(find('[data-curve-date]').textContent).toBe('Mars 2026');
        expect(amounts()).toEqual(['120 €', '320 €', '200 €']);
        expect(find('[data-curve-open]').hidden).toBe(true);
    });

    test('the figures and the cursor follow the mouse, and come back when it leaves', () => {
        start();
        point('pointerenter', 90);
        point('pointermove', 90);
        expect(find('[data-curve-date]').textContent).toBe('Février 2026 · Bien ajouté : Maison');
        expect(amounts()).toEqual(['110 €', '310 €', '200 €']);
        expect(find('.curve-cursor line').getAttribute('x1')).toBe('50');
        expect(find('.curve-cursor circle').getAttribute('cy')).toBe('78');
        expect(find('[data-curve-open]').hidden).toBe(false);
        expect(new URL(find('[data-curve-open]').href).search).toBe('?mois=2026-02');
        point('pointerleave', 500);
        expect(find('[data-curve-date]').textContent).toBe('Mars 2026');
    });

    test('a click keeps the month read, to reach its link', () => {
        start();
        point('pointerdown', 10);
        point('pointerleave', 10);
        point('pointermove', 90);
        expect(find('[data-curve-date]').textContent).toBe('Janvier 2026');
        point('pointerenter', 90);
        point('pointermove', 90);
        expect(find('[data-curve-date]').textContent).toBe('Février 2026 · Bien ajouté : Maison');
    });

    test('a finger reads as it slides, and stops when it scrolls the page', () => {
        start();
        point('pointerdown', 10, { pointerType: 'touch' });
        point('pointermove', 90, { pointerType: 'touch', buttons: 1 });
        expect(find('[data-curve-date]').textContent).toContain('Février 2026');
        point('pointerleave', 90, { pointerType: 'touch' });
        expect(find('[data-curve-date]').textContent).toContain('Février 2026');
        point('pointerdown', 10, { pointerType: 'touch' });
        point('pointercancel', 10, { pointerType: 'touch' });
        expect(find('[data-curve-date]').textContent).toBe('Mars 2026');
    });

    test('the keyboard and the screen readers use a slider that says the figures', () => {
        window.history.replaceState(null, '', '/?mois=2026-03&periode=12');
        start();
        const slider = find('input[type="range"]');
        expect(slider.getAttribute('aria-label')).toBe('Mois lu sur la courbe');
        expect([slider.min, slider.max, slider.value]).toEqual(['0', '2', '2']);
        slider.value = '0';
        slider.dispatchEvent(new Event('input', { bubbles: true }));
        expect(slider.getAttribute('aria-valuetext')).toBe('Janvier 2026, Net 100 €, Brut 300 €, Dettes 200 €');
        expect(new URL(find('[data-curve-open]').href).search).toBe('?mois=2026-01&periode=12');
    });

    test('a year to come has its own figures, and no month to open', () => {
        start({ future: true });
        point('pointermove', 400);
        expect(find('[data-curve-date]').textContent).toBe("En 2027, en euros d'aujourd'hui");
        expect(find('[data-curve-figures="past"]').hidden).toBe(true);
        expect(amounts('future')).toEqual(['500 €', '400 €', '600 €']);
        expect(find('.curve-cursor').classList.contains('is-future')).toBe(true);
        expect(find('[data-curve-open]').hidden).toBe(true);
        expect(find('[data-curve-events] button').hidden).toBe(true);
    });
});

describe('another period, another event', () => {
    const answer = (html) => {
        const fetched = vi.fn(async () => ({ ok: true, redirected: false, text: async () => `<main>${html}</main>` }));
        vi.stubGlobal('fetch', fetched);

        return fetched;
    };

    test('a period replaces the card without leaving the page, and keeps the focus', async () => {
        start();
        const fetched = answer(card({ data: points.slice(0, 3).map((row) => [...row]), period: '12' }));
        const link = find('.segmented a');
        link.focus();
        link.click();
        await vi.waitFor(() => expect(window.location.search).toBe('?mois=2026-03&periode=12'));
        expect(fetched.mock.calls[0][0]).toContain('periode=12');
        expect(document.activeElement.textContent).toBe('1 an');
        expect(document.activeElement.getAttribute('aria-current')).toBe('true');
        // The new card reads its curve too.
        expect(document.querySelectorAll('input[type="range"]')).toHaveLength(1);
        point('pointermove', 90);
        expect(find('[data-curve-date]').textContent).toContain('Février 2026');
    });

    test('an event left out asks for the curve without it', async () => {
        start({ future: true });
        const fetched = answer(card({ future: true }));
        const box = find('input[name="avec[]"]');
        box.checked = false;
        box.dispatchEvent(new Event('change', { bubbles: true }));
        await vi.waitFor(() => expect(fetched).toHaveBeenCalled());
        const url = new URL(fetched.mock.calls[0][0]);
        expect(url.searchParams.getAll('avec[]')).toEqual(['1']);
        expect([url.searchParams.get('periode'), url.searchParams.get('evenements')]).toEqual(['demain', '1']);
    });

    test('a link opened in another tab is left to the browser', () => {
        start();
        const fetched = answer(card());
        window.addEventListener('click', (event) => event.preventDefault(), { once: true });
        find('.segmented a').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true }));
        expect(fetched).not.toHaveBeenCalled();
    });
});
