// Simulation and its scenarios (monthly entry), regressions of 3.10.0: what the sliders show is exactly what is
// computed and saved, no amount travels in an address, and choosing the other adult computes the page again for them.
// Demonstration user no. 15 (tests/e2e/seed.php): Julien earns €4,143 a month, Camille €1,860; budget of this month.
import { expect, logIn, seededUser, test } from './support/helpers.mjs';

// Settings of the simulation written in an address: what 3.10.0 did, and what no request may carry any more.
const SETTINGS_IN_ADDRESS = /[?&](adulte|revenu2?|duree2?|ensuite|epargne|envies)=/;

test('simulation : un scénario prêt, enregistré avec seulement un nom, garde ses montants et ses 36 mois', async ({
    page,
}) => {
    const addresses = [];
    page.on('request', (request) => addresses.push(request.url()));
    await logIn(page, seededUser(15));
    await page.goto('/simulation?scenario=baisse-un-an');
    const months = page.locator('.sim-table tbody tr');
    await expect(months).toHaveCount(36);
    const before = await months.allTextContents();

    // Monthly entry > Scenarios: the ready-made scenario as the model of a new one.
    await page.goto('/saisie/scenarios');
    await page.getByRole('link', { name: /Revenu de Julien réduit de 40/ }).click();
    const income = page.locator('input[name="revenu"]');
    const after = page.locator('input[name="ensuite"]');
    // 60 % of €4,143 rounded to the euro, then the income itself: sliders by steps of €50 made them €2,500 and €4,150.
    await expect(income).toHaveValue('2486');
    await expect(after).toHaveValue('4143');
    await expect(months).toHaveCount(36);
    expect(await months.allTextContents()).toEqual(before);

    // A setting moved, then back: the results are computed again, by POST, for the same amounts.
    const cut = page.locator('input[name="envies"]');
    const computed = page.waitForResponse(
        (response) => response.url().endsWith('/saisie/scenarios/resultat') && response.request().method() === 'POST',
    );
    await cut.focus();
    await cut.press('ArrowRight');
    await cut.press('ArrowLeft');
    await computed;
    await expect(page.locator('[data-simulation-results]')).not.toHaveAttribute('aria-busy', 'true');
    expect(await months.allTextContents()).toEqual(before);

    await page.getByLabel('Nom du scénario').fill('Baisse de revenu de Julien');
    await page.getByRole('button', { name: 'Enregistrer ce scénario' }).click();
    await expect(page).toHaveURL(/\/saisie\/scenarios$/);
    await expect(page.locator('.flash-success')).toContainText('Baisse de revenu de Julien');
    await page.getByRole('link', { name: 'Baisse de revenu de Julien' }).click();
    await expect(income).toHaveValue('2486');
    await expect(after).toHaveValue('4143');
    await expect(months).toHaveCount(36);
    expect(await months.allTextContents()).toEqual(before);
    expect(addresses.filter((url) => SETTINGS_IN_ADDRESS.test(url))).toEqual([]);
});

test("simulation : choisir l'autre adulte recalcule la page pour lui", async ({ page }) => {
    await logIn(page, seededUser(15));
    await page.goto('/saisie/scenarios/nouveau');
    const settings = page.locator('.sim-form');
    await expect(settings).toContainText('Le revenu de Julien après ces périodes');

    // The bounds of the sliders and the first names come from the server: the whole page is computed again.
    await page.getByRole('radio', { name: /Camille/ }).click();
    await expect(page.locator('input[name="adulte"][value="1"]')).toBeChecked();
    await expect(settings).toContainText('Le revenu de Camille après ces périodes');
    await expect(page).toHaveURL(/\/saisie\/scenarios\/apercu$/);
});
