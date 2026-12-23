import { expect, test } from '@playwright/test';

const button = (page) => page.getByRole('button', { name: "Installer l'application" });
const steps = (page) => page.locator('[data-install-steps]');

test.describe('sur un iPhone', () => {
    test.use({
        userAgent:
            'Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.1 Mobile/15E148 Safari/604.1',
    });

    test('installation : le bouton affiche les étapes du navigateur', async ({ page }) => {
        // Chromium runs the test, but no iPhone browser lets a site ask for the installation.
        await page.addInitScript(() => delete Navigator.prototype.install);
        await page.goto('/connexion');
        await expect(steps(page)).toBeEmpty();
        await button(page).click();
        await expect(steps(page).getByRole('listitem')).toHaveText([
            /Touchez Partager/,
            "Choisissez « Sur l'écran d'accueil ».",
            'Touchez « Ajouter ».',
        ]);
    });
});

test('installation : le navigateur la propose lui-même quand il le peut, puis le bouton disparaît', async ({
    page,
}) => {
    await page.goto('/connexion');
    await page.evaluate(() => {
        const offer = new Event('beforeinstallprompt', { cancelable: true });
        offer.prompt = async () => (document.body.dataset.prompted = 'yes');
        window.dispatchEvent(offer);
    });
    await button(page).click();
    await expect(page.locator('body')).toHaveAttribute('data-prompted', 'yes');
    await expect(steps(page)).toBeEmpty();
    await page.evaluate(() => window.dispatchEvent(new Event('appinstalled')));
    await expect(button(page)).toBeHidden();
});

test('installation : Chromium accepte le manifeste et ses icônes', async ({ page }) => {
    await page.goto('/connexion');
    const href = await page.locator('link[rel="manifest"]').evaluate((link) => link.href);
    const { icons } = await (await page.request.get(href)).json();
    expect(icons).toHaveLength(3);
    for (const { src, type } of icons) {
        const icon = await page.request.get(new URL(src, href).href);
        expect(icon.status(), src).toBe(200);
        expect(icon.headers()['content-type'], src).toBe(type);
    }
    // What the browser itself says of them. Nothing else in the way than the private window the tests run in, for the
    // Chromium that tells (the reduced one of the CI does not).
    const client = await page.context().newCDPSession(page);
    expect((await client.send('Page.getAppManifest')).errors).toEqual([]);
    const { installabilityErrors } = await client.send('Page.getInstallabilityErrors');
    expect(installabilityErrors.map((error) => error.errorId).filter((id) => id !== 'in-incognito')).toEqual([]);
});
