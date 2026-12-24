// Savings goals: the flow of each goal at the width of the screen, and its details, folded until they are asked for.
// Demonstration user no. 10 (tests/e2e/seed.php): emergency savings behind, down payment ahead, financial independence.
import { expect, logIn, seededUser, test } from './support/helpers.mjs';

test('objectifs : un flux par objectif, la courbe seulement à l’ouverture du détail', async ({ page }) => {
    await logIn(page, seededUser(10));
    // From a page without a curve: the wealth page, shown after the sign-in, has one.
    await page.goto('/comptes');
    const libraries = [];
    page.on('request', (request) => {
        if (request.url().includes('/chart.umd')) {
            libraries.push(request.url());
        }
    });
    await page.goto('/objectifs');
    const goals = page.locator('section.goal');
    await expect(goals).toHaveCount(3);

    // On a phone: what is saved, what comes at this pace, what is missing, without the accounts.
    const savings = goals.filter({ hasText: 'Épargne de précaution' }).first();
    const flow = savings.locator('svg.sankey').filter({ visible: true });
    await expect(flow).toHaveCount(1);
    await expect(flow.locator('.sankey-name')).toHaveText(['Déjà épargné', 'À votre rythme', 'Il manque', /€$/]);
    expect(await savings.evaluate((card) => card.scrollWidth <= card.clientWidth)).toBe(true);
    // A touch on a part brings out its ribbon, as in the flows of the budget.
    await flow.locator('.sankey-label[data-part^="missing"]').click();
    await expect(flow.locator('.sankey-link[data-part^="missing"]')).toHaveClass(/is-highlighted/);
    await expect(flow.locator('.sankey-link[data-part^="saved"]')).not.toHaveClass(/is-highlighted/);

    // The curve and its library only come with the details.
    const summary = savings.getByText('Évolution mois par mois et détail du calcul');
    const curve = savings.locator('canvas');
    await expect(curve).toBeHidden();
    expect(libraries).toEqual([]);
    await summary.click();
    await expect(savings.getByText('Effort nécessaire')).toBeVisible();
    await expect
        .poll(() => curve.evaluate((canvas) => canvas.width > 300 && window.Chart?.getChart(canvas) !== undefined))
        .toBe(true);
    await goals.nth(1).getByText('Évolution mois par mois et détail du calcul').click();
    await expect
        .poll(() =>
            goals
                .nth(1)
                .locator('canvas')
                .evaluate((canvas) => window.Chart.getChart(canvas) !== undefined),
        )
        .toBe(true);
    expect(libraries).toHaveLength(1);
});
