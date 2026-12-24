import { execFileSync } from 'node:child_process';
import { audit } from './support/accessibility.mjs';
import { expect, freshTotp, logIn, RECOVERY_KEY, seededUser, test, TOTP_SECRET } from './support/helpers.mjs';

const ADMIN = 'gestion';
const ADMIN_PASSWORD = 'une phrase de passe pour administrer';

// First start: the code printed on the server, the account of the administrator, then its authenticator app.
const createAdmin = async (page) => {
    const output = execFileSync('sh', ['-c', '. ci/app-env.sh && ${PHP:-php} bin/console app:admin:setup-code']);
    const [code] = output.toString().match(/[A-Z0-9]{4}(-[A-Z0-9]{4}){3}/);
    await page.goto('/installation');
    await page.locator('#code').fill(code);
    await page.locator('#login').fill(ADMIN);
    await page.locator('#password').fill(ADMIN_PASSWORD);
    await page.locator('#password_confirmation').fill(ADMIN_PASSWORD);
    await page.locator('main form button[type="submit"]').click();
    await expect(page).toHaveURL(/\/installation\/application$/);
    const [secret] = (await page.locator('main').innerText()).replace(/\s/g, '').match(/[A-Z2-7]{32}/);
    await page.locator('#code').fill(await freshTotp(secret, ADMIN));
    await page.locator('main form button[type="submit"]').first().click();
    await expect(page).toHaveURL(/\/admin\/connexion$/);
    return secret;
};

test('mot de passe oublié sans e-mail : un lien de l’administrateur, les données gardées', async ({
    browser,
    page,
}) => {
    // Four codes of an authenticator app, each in its own 30 s window.
    test.setTimeout(300_000);
    const email = seededUser(21);
    const secret = await createAdmin(page);
    await page.locator('input[name="login"]').fill(ADMIN);
    await page.locator('input[name="password"]').fill(ADMIN_PASSWORD);
    await page.locator('main form button[type="submit"]').first().click();
    await expect(page).toHaveURL(/\/admin\/connexion\/code$/);
    await page.locator('input[name="code"]').fill(await freshTotp(secret, ADMIN));
    await page.locator('main form button[type="submit"]').first().click();
    await expect(page).toHaveURL(/\/admin$/);
    await page.goto('/admin/utilisateurs');
    await page.locator('#unlock-code').fill(await freshTotp(secret, ADMIN));
    await page.getByRole('button', { name: /^Déverrouiller/ }).click();
    await expect(page.getByText('Actions déverrouillées pour 10 minutes.')).toBeVisible();

    await test.step('pages accessibles, en-tête sur une seule ligne', async () => {
        for (const path of ['/admin', '/admin/reglages', '/admin/journal', '/admin/utilisateurs']) {
            await audit(page, path);
        }
        const middle = async (locator) => {
            const box = await locator.boundingBox();
            return box.y + box.height / 2;
        };
        for (const width of [1440, 1024, 820, 390]) {
            await page.setViewportSize({ width, height: 844 });
            const [brand, signOut] = [page.locator('header .brand'), page.locator('.admin-logout button')];
            expect.soft(Math.abs((await middle(brand)) - (await middle(signOut))), `${width} px`).toBeLessThan(4);
        }
    });

    // The menu opens next to its button, not in the corner of the page.
    const row = page.locator('.admin-users tbody tr', { hasText: email });
    const button = row.locator('.admin-actions-toggle');
    const menu = row.locator('.admin-actions-list');
    await button.click();
    await expect(menu).toBeVisible();
    const [from, to] = [await button.boundingBox(), await menu.boundingBox()];
    expect(Math.abs(to.x + to.width - from.x - from.width)).toBeLessThan(2);
    expect(Math.min(Math.abs(to.y - from.y - from.height), Math.abs(from.y - to.y - to.height))).toBeLessThan(8);

    await menu.getByRole('button', { name: 'Lien de nouveau mot de passe' }).click();
    const message = page.locator('.flash-success');
    await expect(message).toContainText('valable 24 heures');
    expect(await message.evaluate((box) => box.scrollWidth <= box.clientWidth), 'the long link stays in its box').toBe(
        true,
    );
    const [link] = (await message.innerText()).match(/https?:\/\/\S+/);

    // The user, on their own device, with their recovery key.
    const context = await browser.newContext();
    const own = await context.newPage();
    const password = 'une phrase de passe retrouvée';
    await own.goto(link);
    await own.locator('#password').fill(password);
    await own.locator('#password_confirmation').fill(password);
    await own.locator('#recovery_key').fill(RECOVERY_KEY);
    await own.locator('#code').fill(await freshTotp(TOTP_SECRET, email));
    await own.getByRole('button', { name: 'Changer le mot de passe' }).click();
    await expect(own.getByText('Mot de passe modifié. Vous pouvez vous connecter.')).toBeVisible();
    await logIn(own, email, password);
    await expect(own).toHaveURL(/\/$/);
    await own.goto('/comptes');
    await expect(own.getByRole('link', { name: 'Livret A' })).toBeVisible();
    await context.close();
});
