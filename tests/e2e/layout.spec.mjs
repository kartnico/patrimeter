// Layout: no page of the application is wider than the screen, from a phone to a large computer screen, and the tiles of
// the wealth summary stay inside their card. A block wider than the screen (the budget flows) scrolls in its own frame.
import { expect, installsFromItsMenus, logIn, PASSWORD, seededUser, test } from './support/helpers.mjs';
import { brokenWords, coveredTexts, cutChoices, overflows } from './support/layout.mjs';

const PAGES = [
    '/',
    '/indicateurs',
    '/saisie',
    '/saisie/objectifs',
    '/saisie/objectifs/nouveau',
    '/saisie/scenarios',
    '/saisie/scenarios/choix',
    '/saisie/scenarios/nouveau',
    '/saisie/scenarios/long-terme/nouveau',
    '/comptes',
    '/comptes/nouveau',
    '/comptes/nouveau?famille=objets',
    '/comptes/nouveau?famille=autre',
    '/biens',
    '/biens/nouveau',
    '/objectifs',
    '/budget',
    '/budget/saisie',
    '/budget/foyer',
    '/budget/carbure',
    '/simulation',
    '/simulation/credit',
    '/simulation/long-terme',
    '/defis',
    '/securite',
    '/securite/connexion',
    '/securite/agents-ia',
    '/donnees',
    '/famille',
    '/bienvenue/pyramide',
    '/bienvenue/express',
    '/bienvenue/questions',
];
const WIDTHS = [320, 360, 390, 768, 820, 1024, 1280, 1500];

for (const [locale, user] of [
    ['fr-FR', 17],
    ['en-GB', 16],
]) {
    test.describe(`en ${locale}`, () => {
        test.use({ locale });

        test(`mise en page : aucune page plus large que l’écran, aucun mot coupé, du téléphone au grand écran (${locale})`, async ({
            page,
        }) => {
            test.setTimeout(300_000);
            // The top bar at its fullest, with the installation icon.
            await page.addInitScript(installsFromItsMenus);
            await logIn(page, seededUser(user));
            await page.goto('/comptes');
            const account = await page.locator('.ledger a[href^="/comptes/"]').first().getAttribute('href');
            for (const path of [...PAGES, account]) {
                await page.setViewportSize({ width: WIDTHS[0], height: 844 });
                await page.goto(path);
                await expect(page.locator('h1').first()).toBeVisible();
                for (const width of WIDTHS) {
                    await page.setViewportSize({ width, height: 900 });
                    expect.soft(await overflows(page), `${path}, ${width} px`).toEqual([]);
                    // 360 px: the narrowest phones of today.
                    if (width >= 360) {
                        expect
                            .soft(await brokenWords(page.locator('main')), `mots coupés, ${path}, ${width} px`)
                            .toEqual([]);
                        expect.soft(await cutChoices(page), `choix coupés, ${path}, ${width} px`).toEqual([]);
                    }
                }
            }
        });
    });
}

test('connexion et sécurité : une fois l’identité confirmée, les sessions et le journal tiennent sur un téléphone', async ({
    page,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await logIn(page, seededUser(18));
    await page.goto('/securite/connexion');
    await page.locator('#reauth_password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Confirmer mon identité' }).click();
    await expect(page.getByRole('button', { name: 'Déconnecter mes autres sessions' })).toBeVisible();
    for (const width of WIDTHS) {
        await page.setViewportSize({ width, height: 900 });
        expect.soft(await overflows(page), `${width} px`).toEqual([]);
        // Nothing hidden on the side: on a narrow screen, a row is a block, each value beside its name.
        const cut = await page
            .locator('#sessions .table-scroll, #journal .table-scroll')
            .evaluateAll((tables) => tables.filter((table) => table.scrollWidth > table.clientWidth + 1).length);
        expect.soft(cut, `tableaux coupés, ${width} px`).toBe(0);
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
        const tops = await steps.evaluateAll((items) =>
            items.map((item) => Math.round(item.getBoundingClientRect().top)),
        );
        expect.soft(new Set(tops).size, `rangées, ${width} px`).toBe(1);
        for (const step of await steps.all()) {
            expect.soft(await brokenWords(step), `mots coupés, ${width} px`).toEqual([]);
        }
    }

    // First accounts, level by level: no amount over the name of its level.
    await page.goto('/bienvenue/pyramide');
    for (const width of WIDTHS) {
        await page.setViewportSize({ width, height: 900 });
        expect.soft(await coveredTexts(page.locator('.welcome-levels li')), `pyramide, ${width} px`).toEqual([]);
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
