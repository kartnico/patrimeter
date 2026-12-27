// Challenges: the star to aim at now leads to the monthly entry, which earns it; a floor of the pyramid stands out with its
// medals under the mouse; a medal and a floor open their details in a window of the browser, by touch as with the keyboard.
// Demonstration user no. 22 (tests/e2e/seed.php), for this flow alone: it saves the month.
import { check } from './support/accessibility.mjs';
import { expect, logIn, seededUser, test } from './support/helpers.mjs';

test('défis : la prochaine étoile, gagnée par la saisie du mois', async ({ page }) => {
    await logIn(page, seededUser(22));
    await page.goto('/defis');
    const next = page.locator('.next-star');
    await expect(next.getByRole('heading')).toContainText('Saisissez les soldes');
    await next.getByRole('link', { name: 'Saisir le mois' }).click();
    await expect(page).toHaveURL(/\/saisie$/);
    for (const amount of await page.locator('input[name^="amounts"]').all()) {
        await amount.fill('1000');
    }
    await page.getByRole('button', { name: /^Valider la saisie/ }).click();

    // The Net worth page says nothing of the stars: they are on the Défis page.
    await expect(page.locator('.flash-success')).toContainText('enregistrée');
    await expect(page.locator('main')).not.toContainText('étoile');

    await page.goto('/defis');
    await expect(next.getByRole('heading')).not.toContainText('Saisissez les soldes');
    await expect(page.locator('.year-months .is-due')).toHaveCount(0);
});

test('challenges: a floor under the mouse stands out with its medals, and the other way round', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await logIn(page, seededUser(9));
    await page.goto('/defis');
    const lit = page.locator('.medals > .is-highlighted .medal-button strong');

    await page.locator('.habit-floor').nth(1).hover();
    await expect(lit).toHaveText(['Budget saisi', 'Patrimoine à jour', 'Mois de suite']);
    await expect(page.locator('.habit-floor.is-highlighted')).toContainText('Prendre le rythme');
    await check(page, 'un étage surligné');

    await page.locator('.medals > li').last().hover();
    await expect(page.locator('.habit-floor.is-highlighted')).toContainText('Construire');
    await expect(lit).toHaveText(["Taux d'épargne", 'Objectif']);

    await page.locator('h1').hover();
    await expect(page.locator('.is-highlighted')).toHaveCount(0);
});

test('défis : une médaille et un étage ouvrent leur détail, au doigt et au clavier', async ({ page }) => {
    await logIn(page, seededUser(9));
    await page.goto('/defis');
    const medal = page.locator('.medal-button', { hasText: 'Budget saisi' });
    const details = page.getByRole('dialog', { name: 'Budget saisi' });
    await expect(details).toBeHidden();
    await medal.click();
    await expect(details).toBeVisible();
    await expect(details).toContainText('Encore');
    await check(page, 'une médaille ouverte');
    // The window rises from the bottom of the phone, as wide as the screen; a touch beside it closes it.
    const box = await details.boundingBox();
    expect(box.x).toBe(0);
    expect(Math.round(box.width)).toBe(390);
    expect(Math.round(box.y + box.height)).toBe(844);
    await page.mouse.click(195, 100);
    await expect(details).toBeHidden();

    // With the keyboard: the focus goes in, Escape closes the window and gives it back to the medal.
    await medal.focus();
    await page.keyboard.press('Enter');
    await expect(details.getByRole('button', { name: 'Fermer' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(details).toBeHidden();
    await expect(medal).toBeFocused();

    await page.locator('.habit-floor').getByRole('button', { name: 'Prendre le rythme' }).click();
    const floor = page.getByRole('dialog', { name: 'Prendre le rythme' });
    await expect(floor).toContainText('Étage 2 sur 5');
    await expect(floor.locator('.floor-challenges li')).toHaveCount(3);
    await check(page, 'un étage ouvert');
    await floor.getByRole('button', { name: 'Fermer' }).click();
    await expect(floor).toBeHidden();
});
