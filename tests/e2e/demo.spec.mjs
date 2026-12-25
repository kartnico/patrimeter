// Demonstration mode (DEMO_MODE, enabled by ci/app-env.sh): temporary account opened from the sign-in page, example data,
// the pages of any user, guided tour, arrow of the collapsible budgets, language, actions refused, and sign-out that
// deletes the account.
import { expect, logOut, test } from './support/helpers.mjs';

test('démo : compte temporaire, visite guidée, budgets dépliables, langue, actions refusées, suppression à la déconnexion', async ({
    page,
}) => {
    await page.goto('/connexion');
    await expect(page.locator('.demo-offer')).toContainText('sans inscription');
    await page.getByRole('button', { name: 'Essayer la démo' }).click();
    await expect(page).toHaveURL(/\/$/);
    await expect(page.locator('main')).toContainText('Résidence principale');

    // Guided tour: starts with the demo and says what it is; the page above is that of any user.
    const card = page.locator('.tour-card');
    await expect(card).toContainText('étape 1 sur 17');
    await expect(card).toContainText('données fictives');
    await expect(page.locator('main > :first-child')).toHaveClass(/page-head/);
    // Then highlights each step's element, stops and starts again.
    await card.getByRole('button', { name: 'Suivant' }).click();
    await expect(page.locator('.summary:not(.history-summary)')).toHaveClass(/tour-highlight/);
    // A step of the same page: the card changes without the page loading again, and the server keeps the step.
    await page.evaluate(() => {
        window.tourPageKept = true;
    });
    await card.getByRole('button', { name: 'Suivant' }).click();
    await expect(card).toContainText('La pyramide');
    await expect(card).toContainText('étape 3 sur 17');
    await expect(page.locator('.pyramid-card')).toHaveClass(/tour-highlight/);
    await expect(page.locator('.summary:not(.history-summary)')).not.toHaveClass(/tour-highlight/);
    await expect(card.getByRole('button', { name: 'Précédent' })).toBeEnabled();
    expect(await page.evaluate(() => window.tourPageKept)).toBe(true);
    await expect
        .poll(async () => {
            const html = await (await page.request.get('/')).text();
            return html.includes('data-tour-step="3"');
        })
        .toBe(true);
    await card.getByRole('button', { name: 'Arrêter la visite' }).click();
    await expect(card).toHaveCount(0);
    await page.locator('.account-menu > summary').click();
    await expect(page.locator('.demo-note')).toContainText('Données fictives');
    await page.getByRole('button', { name: 'Lancer la visite guidée' }).click();
    await expect(card).toContainText('étape 1 sur 17');
    // "Next" until a step on another page: that page loads, at the very next step.
    for (let number = 2; number <= 17 && new URL(page.url()).pathname === '/'; number++) {
        await card.getByRole('button', { name: 'Suivant' }).click();
        await expect(card).toContainText(`étape ${number} sur 17`);
    }
    expect(new URL(page.url()).pathname).not.toBe('/');

    // Collapsible budgets: an arrow that turns when the budget is open.
    await page.goto('/budget');
    const shared = page.locator('details.budget-detail').first();
    const summary = shared.locator('summary');
    const arrow = (property) =>
        summary.evaluate((element, name) => getComputedStyle(element, '::before')[name], property);
    expect(await arrow('content')).toBe('"▸"');
    expect(await arrow('transform')).toBe('none');
    await summary.click();
    await expect(shared).toHaveAttribute('open', '');
    await expect.poll(() => arrow('transform')).not.toBe('none');

    // The example data follow the language chosen in the menu, there and back: no page mixes two languages.
    const choose = async (language) => {
        await page.locator('details.locale-menu > summary').click();
        await page.locator('form.locale-form').getByRole('button', { name: language }).click();
    };
    await expect(page.locator('main')).toContainText('Vie courante');
    await choose('English');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.locator('main')).toContainText('Everyday life');
    await expect(page.locator('main')).not.toContainText('Vie courante');
    await page.goto('/objectifs');
    await expect(page.locator('main')).toContainText('Emergency fund');
    await choose('Français');
    await expect(page.locator('main')).toContainText('Épargne de précaution');
    await expect(page.locator('main')).not.toContainText('Emergency fund');

    // Pages of the account: shown as to any user, but what they do is refused, on the spot.
    const refused = page.locator('.flash-error');
    await page.goto('/securite');
    await page.locator('form[action="/securite/langue-des-e-mails"] button').click();
    await expect(page).toHaveURL(/\/securite$/);
    await expect(refused).toContainText('pas disponible dans la démonstration');
    await page.goto('/budget/carbure');
    await page.locator('#carbure-url').fill('https://carbure.example.org');
    await page.locator('#carbure-token').fill('cbt_jeton_de_test');
    await page.locator('form[action="/budget/carbure"] button[type="submit"]').click();
    await expect(page).toHaveURL(/\/budget\/carbure$/);
    await expect(refused).toContainText('pas disponible dans la démonstration');

    await logOut(page);
    await page.goto('/');
    await expect(page).toHaveURL(/\/connexion/);
});
