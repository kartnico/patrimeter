// Administrator of the instance: created once, by the first start, then signed in (admin.spec.mjs, captures.spec.mjs).
import { execFileSync } from 'node:child_process';
import { expect, freshTotp } from './helpers.mjs';

export const ADMIN = 'gestion';
const PASSWORD = 'une phrase de passe pour administrer';

// The code printed on the server, the account, its authenticator app, then the sign-in. Returns the secret of the app.
export const createAdmin = async (page) => {
    const output = execFileSync('sh', ['-c', '. ci/app-env.sh && ${PHP:-php} bin/console app:admin:setup-code']);
    const [code] = output.toString().match(/[A-Z0-9]{4}(-[A-Z0-9]{4}){3}/);
    await page.goto('/installation');
    await page.locator('#code').fill(code);
    await page.locator('#login').fill(ADMIN);
    await page.locator('#password').fill(PASSWORD);
    await page.locator('#password_confirmation').fill(PASSWORD);
    await page.locator('main form button[type="submit"]').click();
    await expect(page).toHaveURL(/\/installation\/application$/);
    const [secret] = (await page.locator('main').innerText()).replace(/\s/g, '').match(/[A-Z2-7]{32}/);
    await page.locator('#code').fill(await freshTotp(secret, ADMIN));
    await page.locator('main form button[type="submit"]').first().click();
    await expect(page).toHaveURL(/\/admin\/connexion$/);
    await page.locator('input[name="login"]').fill(ADMIN);
    await page.locator('input[name="password"]').fill(PASSWORD);
    await page.locator('main form button[type="submit"]').first().click();
    await expect(page).toHaveURL(/\/admin\/connexion\/code$/);
    await page.locator('input[name="code"]').fill(await freshTotp(secret, ADMIN));
    await page.locator('main form button[type="submit"]').first().click();
    await expect(page).toHaveURL(/\/admin$/);
    return secret;
};
