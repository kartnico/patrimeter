// Accessibility (axe-core, WCAG 2.2 A and AA rules): public pages, application screens in light and in dark theme
// (contrasts). Any violation makes the test fail, with the rule and the elements concerned.
import { audit } from './support/accessibility.mjs';
import { logIn, seededUser, test } from './support/helpers.mjs';

const PUBLIC_PAGES = ['/connexion', '/inscription', '/mot-de-passe-oublie'];
const APP_PAGES = [
    '/',
    '/rapport',
    '/rapport?montants=0',
    '/rapport?montants=0&etoiles=1',
    '/?periode=tout&vue=niveaux',
    '/saisie',
    '/comptes',
    '/comptes/nouveau',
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
        await context.close();
    });
}

test('accessibilité : compte famille', async ({ page }) => {
    await logIn(page, seededUser('famille'));
    for (const path of FAMILY_PAGES) {
        await audit(page, path);
    }
});
