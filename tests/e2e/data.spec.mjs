import { expect, logIn, parseAmount, seededUser, test } from './support/helpers.mjs';

test("thème : la bascule s'applique sans rechargement et persiste", async ({ page }) => {
    await page.goto('/connexion');
    const html = page.locator('html');
    await page.getByRole('button', { name: /thème/i }).click();
    const first = await html.getAttribute('data-theme');
    expect(['light', 'dark']).toContain(first);
    await page.reload();
    await expect(html).toHaveAttribute('data-theme', first);
    await page.getByRole('button', { name: /thème/i }).click();
    await expect(html).toHaveAttribute('data-theme', first === 'dark' ? 'light' : 'dark');
});

test('thème : la bascule fonctionne aussi sans JavaScript', async ({ browser, baseURL }) => {
    const context = await browser.newContext({ baseURL, javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto('/connexion');
    const before = await page.locator('html').getAttribute('data-theme');
    await page.getByRole('button', { name: /thème/i }).click();
    await expect(page.locator('html')).not.toHaveAttribute('data-theme', before ?? '');
    await context.close();
});

test("saisie mensuelle : le montant saisi se retrouve sur l'accueil", async ({ page }) => {
    await logIn(page, seededUser(6));
    await page.goto('/saisie');
    await page.getByLabel('Livret A').fill('12 345,67');
    await page.getByRole('button', { name: /Valider la saisie/ }).click();
    await expect(page).toHaveURL(/\?mois=/);
    await page.goto('/comptes');
    const row = page
        .locator('li, tr')
        .filter({ has: page.getByRole('link', { name: 'Livret A' }) })
        .first();
    await expect(row).toContainText('12');
    expect(parseAmount(await row.innerText())).toBeCloseTo(12345.67, 2);
});

test('bien immobilier : le bien et ses crédits se créent ensemble, selon la part', async ({ page }) => {
    await logIn(page, seededUser(7));
    await page.goto('/biens');
    await page.getByRole('link', { name: 'Nouveau bien' }).click();
    await page.getByRole('radio', { name: 'LMNP' }).check();
    await page.locator('#name').fill('Maison de test');
    await page.getByLabel('Valeur totale du bien').fill('200 000');
    await page.getByText('Plus de détails').click();
    await page.getByLabel('Votre part').fill('50');
    // The loans show once the user says that there is one, a single line to start with.
    await expect(page.locator('#loan-amount-0')).toBeHidden();
    await page.getByRole('radio', { name: 'Oui' }).check();
    await expect(page.locator('[data-loan-row]')).toHaveCount(1);
    await page.locator('#loan-amount-0').fill('100 000');
    await page.locator('#loan-name-0').fill('Prêt commun');
    await page.getByRole('button', { name: 'Ajouter un crédit' }).click();
    await page.locator('#loan-amount-1').fill('10 000');
    await page.locator('#loan-name-1').fill('Prêt personnel');
    await page.locator('#loan-mode-1').selectOption('own');
    await page.getByRole('button', { name: 'Ajouter le bien' }).click();

    await expect(page).toHaveURL(/\/biens$/);
    const card = page.locator('.property').filter({ hasText: 'Maison de test' });
    await expect(card.getByText('Prêt personnel')).toBeVisible();
    expect(parseAmount(await card.locator('.property-net td').innerText())).toBe(40000);

    // A loan added later is tied to it at once: how it counts shows with the property.
    await page.goto('/comptes/nouveau?famille=credit');
    await expect(page.getByLabel('Le montant saisi est')).toBeHidden();
    await page.getByLabel('Bien financé').selectOption({ label: 'Maison de test' });
    await expect(page.getByLabel('Le montant saisi est')).toBeVisible();
});

test('ajouter : on cherche avec ses mots, le formulaire court demande un montant et le nom peut rester vide', async ({
    page,
}) => {
    await logIn(page, seededUser(11));
    await page.goto('/comptes');
    await page.getByRole('link', { name: '+ Ajouter' }).click();
    const tiles = page.locator('[data-kinds] a');
    await expect(tiles).toHaveCount(12);

    // Without case nor accents, in the names of the types and in their other words.
    const search = page.getByLabel('Chercher');
    const found = page.locator('[data-kind-results] a:visible');
    await search.fill('RESIDENCE');
    await expect(found.first()).toHaveText('Résidence principale');
    await search.fill('zzz');
    await expect(found).toHaveCount(0);
    await expect(page.getByRole('status')).toHaveText('Aucun type ne correspond : choisissez Autre.');
    await expect(tiles.first()).toBeVisible();
    await search.fill('ldds');
    await expect(found).toHaveCount(1);
    await expect(tiles.first()).toBeHidden();
    await search.press('Enter');

    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Livret');
    await expect(page.getByRole('radio', { name: 'LDDS' })).toBeChecked();
    await expect(page.locator('#name')).toHaveAttribute('placeholder', 'LDDS');
    await page.getByRole('radio', { name: 'LEP' }).check();
    await expect(page.locator('#name')).toHaveAttribute('placeholder', 'LEP');
    await page.getByLabel('Solde actuel').fill('4 321,09');
    await page.getByRole('button', { name: 'Ajouter le compte' }).click();

    await expect(page).toHaveURL(/\/comptes$/);
    const row = page
        .locator('li, tr')
        .filter({ has: page.getByRole('link', { name: 'LEP', exact: true }) })
        .first();
    expect(parseAmount(await row.innerText())).toBeCloseTo(4321.09, 2);
});

test('nouveau compte : on tape dans le type, la liste ne garde que ce qui contient le texte, sans casse ni accents', async ({
    page,
}) => {
    await logIn(page, seededUser(10));
    await page.goto('/comptes/nouveau?famille=autre');
    const type = page.getByRole('combobox', { name: 'Type' });
    // Options of the typing list only (the other lists of the page have options too).
    const options = page.getByRole('listbox').getByRole('option');

    await type.click();
    // 54 types, minus the 12 property types (created from the property form).
    await expect(options).toHaveCount(42);

    await type.fill('LIVRET');
    await expect(options).toHaveCount(3);
    await type.press('Enter');
    await expect(type).toHaveValue(/Livret/);
    await expect(page.locator('#type_id')).toHaveValue(/\d+/);

    // The chosen type sets the level and the nature.
    await type.fill('epargne');
    await page.getByRole('option', { name: /Épargne salariale/ }).click();
    await expect(page.locator('#level_code')).toHaveValue('actions');

    await type.fill('zzz');
    await expect(options).toHaveCount(0);
    await expect(page.getByText('Aucun type ne correspond.').first()).toBeVisible();
    await type.press('Escape');
    await expect(type).toHaveValue(/Épargne salariale/);

    // With a choice made, a click shows the whole list again; so does the arrow of the field.
    await type.click();
    await expect(options).toHaveCount(42);
    await type.press('Escape');
    await page.locator('.combobox-toggle').click();
    await expect(options).toHaveCount(42);

    await type.fill('LIVRET');
    const second = await options.nth(1).innerText();
    await type.press('ArrowDown');
    await type.press('Enter');
    await expect(type).toHaveValue(second);
});

test('rappel de saisie : chaque rythme ne montre que ses listes, et la page donne la date du prochain', async ({
    page,
}) => {
    await logIn(page, seededUser(5));
    await page.goto('/securite');
    const form = page.locator('.reminder-form');
    const shown = form.locator('select:visible');
    await expect(form.getByRole('radio', { name: 'Jamais' })).toBeChecked();
    await expect(shown).toHaveCount(0);
    await form.getByRole('radio', { name: 'Chaque mois, à date fixe' }).check();
    await expect(shown).toHaveCount(2);
    await expect(form.getByLabel('Date', { exact: true })).toBeVisible();
    await form.getByRole('radio', { name: 'Chaque mois, un jour de la semaine' }).check();
    await expect(shown).toHaveCount(3);
    await form.getByRole('radio', { name: 'Chaque semaine' }).check();
    await expect(shown).toHaveCount(2);

    await form.getByLabel('Jour', { exact: true }).selectOption({ label: 'jeudi' });
    await form.getByLabel('Heure', { exact: true }).selectOption({ label: 'vers 20 h' });
    await form.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.locator('.flash-success')).toContainText('un e-mail tous les jeudis, vers 20 h');
    await expect(page.locator('.reminder-next')).toHaveText(
        /^Prochain rappel\s: jeudi \d{2}\/\d{2}\/\d{4}, vers 20 h\.$/,
    );
    await expect(form.getByRole('radio', { name: 'Chaque semaine' })).toBeChecked();
});

test("saisie : les soldes d'un autre mois, choisi dans le calendrier, se copient sans être enregistrés", async ({
    page,
}) => {
    await logIn(page, seededUser(12));
    await page.goto('/saisie');
    const source = page.locator('#copy-from');

    await page.getByRole('button', { name: 'Choisir le mois dans un calendrier' }).click();
    await page.getByRole('button', { name: 'Année précédente', exact: true }).click();
    await page.getByRole('button', { name: /^mars \d{4}$/ }).click();
    await expect(source).toHaveValue(/^\d{4}-03$/);
    await expect(page.getByRole('button', { name: /^mars \d{4}$/ })).toBeHidden();

    await page.getByRole('button', { name: 'Copier', exact: true }).click();
    await expect(page).toHaveURL(/depuis=\d{4}-03/);
    await expect(page.locator('p.flash')).toContainText('copiés');
    await expect(page.locator('.badge-copied').first()).toBeVisible();
});

test("saisie : le total du niveau et l'écart suivent la frappe, Entrée passe au champ suivant sans envoyer", async ({
    page,
}) => {
    await logIn(page, seededUser(13));
    await page.goto('/saisie');
    const field = page.getByLabel('Livret A');
    const row = page.locator('[data-entry-row]').filter({ has: field });
    const total = page.locator('[data-entry-level]').filter({ has: field }).locator('[data-level-total]');
    const before = parseAmount(await total.innerText());
    const initial = parseAmount(await field.inputValue());

    await field.fill(String(Math.round(initial) + 100));
    await expect
        .poll(async () => parseAmount(await total.innerText()))
        .toBeCloseTo(before - initial + Math.round(initial) + 100, 2);
    await expect(row.locator('[data-entry-diff]')).toContainText(' vs ');

    await field.press('Enter');
    await expect(row).toHaveClass(/is-touched/);
    await expect(row.locator('.status-confirmed')).toBeVisible();
    await expect(field).not.toBeFocused();
    await expect(page).toHaveURL(/\/saisie$/);

    // Escape restores the suggested amount.
    await field.focus();
    await field.press('Escape');
    expect(parseAmount(await field.inputValue())).toBeCloseTo(initial, 2);
    await expect(row).not.toHaveClass(/is-touched/);

    // "=" takes the previous month's balance, confirms it and moves to the next field.
    const same = row.locator('[data-entry-same]');
    const previous = Number(await row.getAttribute('data-previous')) / 100;
    await expect(same).toBeVisible();
    await same.click();
    expect(parseAmount(await field.inputValue())).toBeCloseTo(previous, 2);
    await expect(row).toHaveClass(/is-touched/);
    await expect(same).toBeHidden();
    await expect(field).not.toBeFocused();
});
