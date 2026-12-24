// Challenges: the star to aim at now leads to the monthly entry, which celebrates it; a medal and a floor of the pyramid
// open their details in a window of the browser, by touch as with the keyboard.
// Demonstration user no. 22 (tests/e2e/seed.php), for this flow alone: it saves the month.
import { check } from './support/accessibility.mjs';
import { expect, logIn, seededUser, test } from './support/helpers.mjs';

test('défis : la prochaine étoile, fêtée après la saisie du mois', async ({ page }) => {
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

    // On the wealth page, once: the medals of the stars just earned.
    const moment = page.locator('.game-moment');
    await expect(moment.getByRole('heading')).toHaveText(/^Nouvelles? étoiles? !$/);
    await expect(moment.locator('.moment-medals')).toContainText('Premiers pas');
    await page.reload();
    await expect(moment).toHaveCount(0);

    await page.goto('/defis');
    await expect(next.getByRole('heading')).not.toContainText('Saisissez les soldes');
    await expect(page.locator('.year-months .is-due')).toHaveCount(0);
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
