// Elements wider than the page, and tiles of the wealth summary that leave their card (layout.spec.mjs, designs.spec.mjs).
export const overflows = (page) =>
    page.evaluate(() => {
        const found = [];
        if (document.documentElement.scrollWidth > window.innerWidth + 1) {
            found.push(`page : ${document.documentElement.scrollWidth} px pour ${window.innerWidth} px`);
        }
        for (const card of document.querySelectorAll('.summary')) {
            const right = card.getBoundingClientRect().right;
            for (const tile of card.querySelectorAll('.summary-figures > div')) {
                if (tile.getBoundingClientRect().right > right + 1) {
                    found.push(`case « ${tile.querySelector('dt')?.textContent?.trim()} » hors de la synthèse`);
                }
            }
        }
        return found;
    });
