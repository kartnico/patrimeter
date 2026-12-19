// Layout: no page of the application is wider than the screen, from a phone to a large computer screen, and the tiles of
// the wealth summary stay inside their card. A block wider than the screen (the budget flows) scrolls in its own frame.
import { expect, logIn, seededUser, test } from './support/helpers.mjs';
import { overflows } from './support/layout.mjs';

const PAGES = [
    '/',
    '/saisie',
    '/comptes',
    '/biens',
    '/objectifs',
    '/budget',
    '/budget/saisie',
    '/simulation',
    '/simulation/credit',
    '/defis',
    '/securite',
];
const WIDTHS = [390, 820, 1024, 1280, 1500];

test('mise en page : aucune page plus large que l’écran, du téléphone au grand écran', async ({ page }) => {
    test.setTimeout(300_000);
    await logIn(page, seededUser(17));
    for (const path of PAGES) {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(path);
        await expect(page.locator('h1').first()).toBeVisible();
        for (const width of WIDTHS) {
            await page.setViewportSize({ width, height: 900 });
            expect.soft(await overflows(page), `${path}, ${width} px`).toEqual([]);
        }
    }
});

test('premier démarrage : les cinq étapes sur une ligne, aucun mot coupé, du petit téléphone à l’ordinateur', async ({
    page,
}) => {
    await logIn(page, seededUser(19));
    await page.goto('/bienvenue/organisation');
    const steps = page.getByRole('navigation', { name: 'Premier démarrage' }).locator('li');
    await expect(steps).toHaveCount(5);
    for (const width of [320, 390, 820, 1280]) {
        await page.setViewportSize({ width, height: 844 });
        const problems = await steps.evaluateAll((items) => {
            const found = [];
            const tops = new Set(items.map((item) => Math.round(item.getBoundingClientRect().top)));
            if (tops.size > 1) {
                found.push(`${tops.size} rangées`);
            }
            for (const item of items) {
                const walker = document.createTreeWalker(item, NodeFilter.SHOW_TEXT);
                for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                    if (node.parentElement.closest('.visually-hidden')) {
                        continue;
                    }
                    // A word cut in two takes two boxes.
                    for (const word of node.data.matchAll(/\S+/g)) {
                        const range = document.createRange();
                        range.setStart(node, word.index);
                        range.setEnd(node, word.index + word[0].length);
                        if (range.getClientRects().length > 1) {
                            found.push(`« ${word[0]} » coupé`);
                        }
                    }
                }
            }
            return found;
        });
        expect.soft(problems, `${width} px`).toEqual([]);
    }
});

test('téléphone : quatre entrées et « Plus » dans la barre, la saisie au centre, les menus ouverts par le bas', async ({
    page,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await logIn(page, seededUser(18));
    await page.goto('/');
    const nav = page.getByRole('navigation', { name: 'Navigation principale' });
    const entry = nav.getByRole('link', { name: 'Saisie' });
    await expect(entry).toBeInViewport();
    // The monthly entry in the middle of the bar, within thumb's reach.
    const box = await entry.boundingBox();
    expect(Math.abs(box.x + box.width / 2 - 195)).toBeLessThan(40);
    await expect(nav.getByRole('link', { name: 'Simulation' })).toBeHidden();
    await nav.locator('.nav-more > summary').click();
    const items = nav.locator('.nav-more-items');
    // Opened from the bottom of the screen.
    expect((await items.boundingBox()).y + (await items.boundingBox()).height).toBeGreaterThan(800);
    await nav.getByRole('link', { name: 'Simulation' }).click();
    await expect(page).toHaveURL(/\/simulation$/);
    await expect(nav.locator('.nav-more > summary')).toHaveAttribute('data-current', '');
});
