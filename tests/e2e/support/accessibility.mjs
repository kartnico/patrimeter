// Audit of a page by axe-core (accessibility.spec.mjs, admin.spec.mjs).
import AxeBuilder from '@axe-core/playwright';
import { expect } from '@playwright/test';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

export async function audit(page, path) {
    await page.goto(path);
    await expect(page.locator('h1').first()).toBeVisible();
    // Whole page in the viewport: the sticky bars (monthly and budget entry) sit in their place instead of covering,
    // at the bottom of the screen, whichever field happens to be there; target sizes are measured without this
    // scroll artefact (keyboard focus stays above the bars: scroll-padding-bottom in app.css).
    const width = page.viewportSize()?.width ?? 1280;
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    await page.setViewportSize({ width, height: Math.min(Math.max(height, 720), 10000) });
    const { violations } = await new AxeBuilder({ page }).withTags(TAGS).analyze();
    const summary = violations.map(
        (violation) =>
            `${violation.id} (${violation.impact}) : ${violation.help} — ` +
            violation.nodes
                .slice(0, 3)
                .map((node) => node.target.join(' '))
                .join(' | '),
    );
    expect.soft(summary, `violations d'accessibilité sur ${path}`).toEqual([]);
}
