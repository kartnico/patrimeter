import { expect, logIn, seededUser, test } from './support/helpers.mjs';

// The payment itself needs Stripe: tests/Functional/SubscriptionTest.php simulates it. Here, what only a browser shows.
test('retour de Stripe : le cookie de session, absent en venant d’un autre site, suit à la page d’après', async ({
    page,
    baseURL,
}) => {
    await logIn(page, seededUser(20));
    // Another site for the browser: 127.0.0.1 instead of localhost.
    const elsewhere = new URL('/ailleurs', baseURL.replace('localhost', '127.0.0.1')).href;
    await page.route(elsewhere, (route) =>
        route.fulfill({ contentType: 'text/html', body: `<a href="${baseURL}/securite/abonnement/retour">Retour</a>` }),
    );
    await page.goto(elsewhere);
    await page.getByRole('link', { name: 'Retour' }).click();
    await page.waitForURL('**/securite/abonnement');
    // Still signed in: the page is unknown (this instance is free), instead of the sign-in page.
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Page introuvable');
    await page.goto('/');
    await expect(page).toHaveURL(`${baseURL}/`);
});
