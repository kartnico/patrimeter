import { readFile } from 'node:fs/promises';
import { expect, logIn, seededUser, test } from './support/helpers.mjs';

test("rapport : la carte occupe l'écran du téléphone et son image s'enregistre", async ({ page }) => {
    await logIn(page, seededUser(14));
    await page.goto('/rapport');

    const card = await page.locator('[data-report-card]').boundingBox();
    expect(card.x).toBe(0);
    expect(card.width).toBeGreaterThanOrEqual(389);
    expect(card.height).toBeGreaterThan(844 - 100);
    // The only button of the card shows below it without scrolling. This browser shares nothing: it saves the picture.
    const save = page.getByRole('button', { name: "Enregistrer l'image" });
    await expect(save).toBeInViewport();

    const [download] = await Promise.all([page.waitForEvent('download'), save.click()]);
    expect(download.suggestedFilename()).toMatch(/^patrimeter-\d{4}-\d{2}\.jpg$/);
    const bytes = await readFile(await download.path());
    expect([...bytes.subarray(0, 3)]).toEqual([0xff, 0xd8, 0xff]);
    await expect(page.getByRole('status')).toContainText('Image enregistrée');
});

for (const colorScheme of ['light', 'dark']) {
    test(`report: one button hands a light picture to the share sheet, ${colorScheme} theme`, async ({
        browser,
        baseURL,
    }) => {
        const context = await browser.newContext({
            baseURL,
            locale: 'fr-FR',
            colorScheme,
            viewport: { width: 390, height: 844 },
        });
        const page = await context.newPage();
        // The share sheet of a phone, which this browser does not have.
        await page.addInitScript(() => {
            navigator.canShare = () => true;
            navigator.share = async (data) => {
                window.shared = data;
            };
        });
        await logIn(page, seededUser(15));
        await page.goto('/rapport');
        const background = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);

        await page.getByRole('button', { name: "Partager l'image" }).click();
        await expect.poll(() => page.evaluate(() => Boolean(window.shared))).toBe(true);

        const picture = await page.evaluate(async () => {
            const [file] = window.shared.files;
            const image = await createImageBitmap(file);
            const canvas = new OffscreenCanvas(image.width, image.height);
            const context = canvas.getContext('2d');
            context.drawImage(image, 0, 0);
            const { data } = context.getImageData(0, 0, image.width, image.height);
            let light = 0;
            for (let i = 0; i < data.length; i += 4) {
                light += data[i] > 200 && data[i + 1] > 200 && data[i + 2] > 200 ? 1 : 0;
            }
            return {
                given: Object.keys(window.shared),
                type: file.type,
                size: [image.width, image.height],
                light: light / (data.length / 4),
            };
        });
        expect(picture).toMatchObject({ given: ['files'], type: 'image/jpeg', size: [1080, 1350] });
        // Its ground is white, never black, whatever the theme; the page keeps its own.
        expect(picture.light).toBeGreaterThan(0.5);
        expect(await page.evaluate(() => getComputedStyle(document.body).backgroundColor)).toBe(background);
        expect(await page.locator('html').getAttribute('data-theme')).toBeNull();
        await context.close();
    });
}
