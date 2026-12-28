// Accessibility (axe-core, WCAG 2.2 A and AA rules): public pages, application screens in light and in dark theme
// (contrasts). Any violation makes the test fail, with the rule and the elements concerned.
import { audit, check } from './support/accessibility.mjs';
import { expect, logIn, seededUser, test } from './support/helpers.mjs';

const PUBLIC_PAGES = ['/connexion', '/inscription', '/mot-de-passe-oublie'];
const APP_PAGES = [
    '/',
    '/rapport',
    '/rapport?montants=0',
    '/rapport?montants=0&etoiles=1',
    '/?periode=demain',
    '/saisie',
    '/comptes',
    '/comptes/nouveau',
    '/comptes/nouveau?famille=livret',
    '/comptes/nouveau?famille=credit',
    '/comptes/nouveau?famille=autre',
    '/biens',
    '/biens/nouveau',
    '/objectifs',
    '/saisie/objectifs',
    '/saisie/objectifs/nouveau',
    '/budget',
    '/budget/saisie',
    '/budget/foyer',
    '/budget/carbure',
    '/securite',
    '/securite/connexion',
    '/securite/agents-ia',
    '/donnees',
    '/famille',
    '/defis',
    '/simulation',
    '/simulation/credit',
    '/saisie/scenarios',
    '/saisie/scenarios/nouveau',
    '/bienvenue/pyramide',
    '/bienvenue/express',
    '/bienvenue/questions',
];
// Demonstration family account: views of the family (choice of the perimeter, imported accounts, read-only budget).
const FAMILY_PAGES = ['/', '/budget', '/famille'];

test('accessibilité : pages publiques', async ({ page }) => {
    for (const path of PUBLIC_PAGES) {
        await audit(page, path);
    }
});

for (const [theme, user] of [
    ['light', 14],
    ['dark', 15],
]) {
    test(`accessibilité : écrans de l'application, thème ${theme === 'light' ? 'clair' : 'sombre'}`, async ({
        browser,
        baseURL,
    }) => {
        // Reduced motion: contrasts measured on steady pages, not on a message still fading in.
        const context = await browser.newContext({
            baseURL,
            locale: 'fr-FR',
            colorScheme: theme,
            reducedMotion: 'reduce',
        });
        const page = await context.newPage();
        await logIn(page, seededUser(user));
        for (const path of APP_PAGES) {
            await audit(page, path);
        }
        // A link shown as a button keeps its text readable under the pointer.
        await page.goto('/saisie/objectifs');
        await page.locator('a.btn-primary').first().hover();
        await check(page, 'un bouton sous le pointeur');
        // On a computer, tabs and filters light up under the pointer like the entries of the menu.
        await page.setViewportSize({ width: 1280, height: 900 });
        const background = (link) => link.evaluate((element) => getComputedStyle(element).backgroundColor);
        for (const [path, tab] of [
            ['/simulation', '.segmented a'],
            ['/budget/foyer', '.scope-tabs a'],
            ['/budget', '.flow-filter-options label'],
        ]) {
            await page.goto(path);
            const entry = page.locator('.nav a:not([aria-current])').first();
            await entry.hover();
            const lit = await background(entry);
            const last = page.locator(tab).last();
            expect(await background(last), `${path}, au repos`).not.toBe(lit);
            await last.hover();
            expect(await background(last), `${path}, sous le pointeur`).toBe(lit);
            await check(page, `${path}, un onglet sous le pointeur`);
        }
        await context.close();
    });
}

test('accessibilité : compte famille', async ({ page }) => {
    await logIn(page, seededUser('famille'));
    for (const path of FAMILY_PAGES) {
        await audit(page, path);
    }
});
