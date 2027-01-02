import { expect, installsFromItsMenus, logIn, seededUser, test } from './support/helpers.mjs';

const menu = (page) => page.locator('.install-menu');
const steps = (page) => page.locator('[data-install-steps]');
const button = (page) => menu(page).getByRole('button', { name: 'Installer', exact: true });

test.describe('sur un iPhone, avec Edge', () => {
    test.use({
        userAgent:
            'Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.0 EdgiOS/157.0.0.0 Mobile/15E148 Safari/605.1.15',
    });

    test('installation : une icône de la barre du haut ouvre les étapes du navigateur', async ({ page }) => {
        // Chromium runs the test, but no browser of an iPhone lets a site ask for the installation.
        await page.addInitScript(installsFromItsMenus);
        await page.goto('/connexion');
        await expect(steps(page)).toBeHidden();
        await menu(page).locator('summary').click();
        await expect(button(page)).toBeHidden();
        await expect(steps(page).getByRole('listitem')).toHaveText([
            /^Touchez «\sPartager\s»/,
            /^Touchez «\sSur l'écran d'accueil\s»\. .+ «\sEn voir plus\s»\.$/,
            /«\sOuvrir comme app web\s» activé, puis touchez «\sAjouter\s»\.$/,
        ]);
        await page.keyboard.press('Escape');
        await expect(steps(page)).toBeHidden();

        // Still there once signed in, beside the shield, at the same height and of the same size.
        await logIn(page, seededUser(18));
        await expect(menu(page)).toBeVisible();
        const [install, shield] = [await menu(page).boundingBox(), await page.locator('.shield-menu').boundingBox()];
        expect(install.x + install.width).toBeLessThan(shield.x);
        expect([install.y, install.width, install.height]).toEqual([shield.y, shield.width, shield.height]);
    });
});

test('installation : le navigateur la propose lui-même quand il le peut, puis l’icône disparaît', async ({ page }) => {
    await page.goto('/connexion');
    await page.evaluate(() => {
        const offer = new Event('beforeinstallprompt', { cancelable: true });
        offer.prompt = async () => (document.body.dataset.prompted = 'yes');
        window.dispatchEvent(offer);
    });
    await menu(page).locator('summary').click();
    await expect(steps(page)).toBeEmpty();
    await button(page).click();
    await expect(page.locator('body')).toHaveAttribute('data-prompted', 'yes');
    await page.evaluate(() => window.dispatchEvent(new Event('appinstalled')));
    await expect(menu(page)).toBeHidden();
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
