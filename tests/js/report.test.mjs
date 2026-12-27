// Sharing the report picture (assets/js/report.js) in a simulated DOM: one button, which opens the share sheet of the device
// or saves the picture. The canvas is stubbed: jsdom does not draw.
import { afterEach, beforeAll, describe, expect, test } from 'vitest';

const SAVED = 'Image enregistrée : ajoutez-la à votre message.';
const REFUSED = "Le partage n'a pas abouti : l'image est enregistrée, ajoutez-la à votre message.";
const shared = [];
const saved = [];
let themeWhileDrawing;

beforeAll(async () => {
    const context = new Proxy(
        {},
        { get: (target, name) => (name === 'measureText' ? () => ({ width: 10 }) : () => {}) },
    );
    HTMLCanvasElement.prototype.getContext = () => {
        themeWhileDrawing = document.documentElement.getAttribute('data-theme');
        return context;
    };
    HTMLCanvasElement.prototype.toBlob = (done, type) => done(new Blob(['picture'], { type }));
    if (!('viewBox' in SVGSVGElement.prototype)) {
        Object.defineProperty(SVGSVGElement.prototype, 'viewBox', {
            get: () => ({ baseVal: { width: 100, height: 80 } }),
        });
    }
    URL.createObjectURL = () => 'blob:report';
    URL.revokeObjectURL = () => {};
    HTMLAnchorElement.prototype.click = function () {
        saved.push(this.download);
    };
    await import('../../assets/js/report.js');
});

afterEach(() => {
    shared.length = 0;
    saved.length = 0;
    document.documentElement.removeAttribute('data-theme');
});

/** The report page on a device: whether it can share files, and what its share sheet answers. */
async function page(canShare, answer = () => Promise.resolve()) {
    Object.defineProperty(navigator, 'canShare', { value: () => canShare, configurable: true });
    Object.defineProperty(navigator, 'share', {
        value: (data) => {
            shared.push(data);
            return answer();
        },
        configurable: true,
    });
    document.body.innerHTML = `
        <article data-report-card><p class="report-brand">Patrimeter</p><h1>Patrimoine <span>novembre 2026</span></h1>
            <svg class="pyramid" viewBox="0 0 100 80"></svg><footer class="report-foot"><p>Établi avec Patrimeter</p></footer>
        </article>
        <section data-report-share hidden data-share-file="patrimeter-2026-11.jpg" data-share-save="Enregistrer l'image"
                 data-share-saved="${SAVED}" data-share-failed="Échec" data-share-refused="${REFUSED}">
            <button type="button" data-share>Partager l'image</button>
            <p role="status" data-share-status></p>
        </section>`;
    document.dispatchEvent(new Event('DOMContentLoaded'));
    await settle();
    const panel = document.querySelector('[data-report-share]');
    return { panel, button: panel.querySelector('button'), status: panel.querySelector('[data-share-status]') };
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

describe('report picture', () => {
    test('the button opens the share sheet with the picture alone, a JPEG', async () => {
        const { panel, button, status } = await page(true);
        expect(panel.hidden).toBe(false);
        expect(button.textContent).toBe("Partager l'image");

        button.click();
        await settle();

        expect(shared.map((data) => Object.keys(data))).toEqual([['files']]);
        expect(shared[0].files.map((file) => [file.name, file.type])).toEqual([
            ['patrimeter-2026-11.jpg', 'image/jpeg'],
        ]);
        expect(saved).toEqual([]);
        expect(status.textContent).toBe('');
    });

    test.each([['AbortError'], ['InvalidStateError']])(
        'a share sheet closed, or already open, says nothing (%s)',
        async (name) => {
            const { button, status } = await page(true, () => Promise.reject(new DOMException('', name)));

            button.click();
            await settle();

            expect(saved).toEqual([]);
            expect(status.textContent).toBe('');
        },
    );

    test('a refused share saves the picture instead, and says so', async () => {
        const { button, status } = await page(true, () => Promise.reject(new DOMException('', 'NotAllowedError')));

        button.click();
        await settle();

        expect(saved).toEqual(['patrimeter-2026-11.jpg']);
        expect(status.textContent).toBe(REFUSED);
    });

    test('where nothing can be shared, the same button saves the picture', async () => {
        const { button, status } = await page(false);
        expect(button.textContent).toBe("Enregistrer l'image");

        button.click();

        expect(shared).toEqual([]);
        expect(saved).toEqual(['patrimeter-2026-11.jpg']);
        expect(status.textContent).toBe(SAVED);
    });

    test.each([['dark'], [null]])(
        'the picture is drawn in the light colours, the page keeps its theme (%s)',
        async (theme) => {
            if (theme) {
                document.documentElement.setAttribute('data-theme', theme);
            }

            await page(true);

            expect(themeWhileDrawing).toBe('light');
            expect(document.documentElement.getAttribute('data-theme')).toBe(theme);
        },
    );
});
