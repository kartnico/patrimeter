// Elements wider than the page, and tiles of the wealth summary that leave their card (layout.spec.mjs, designs.spec.mjs).
// The folded blocks of the page are opened first.
export const overflows = (page) =>
    page.evaluate(() => {
        const found = [];
        for (const details of document.querySelectorAll('main details')) {
            details.open = true;
        }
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

// Words of an element cut in two by the end of a line ("Cryptoacti / fs"). A break after a hyphen is a normal one.
export const brokenWords = (locator) =>
    locator.evaluate((element) => {
        const found = new Set();
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
        for (let node = walker.nextNode(); node; node = walker.nextNode()) {
            if (
                node.parentElement.closest('.visually-hidden, code, pre, script, details:not([open]) > :not(summary)')
            ) {
                continue;
            }
            for (const word of node.data.matchAll(/[^\s-]+/g)) {
                const range = document.createRange();
                range.setStart(node, word.index);
                range.setEnd(node, word.index + word[0].length);
                // A word cut in two takes two boxes, one under the other.
                if (new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size > 1) {
                    found.add(word[0]);
                }
            }
        }
        return [...found];
    });

// Choices wider than the list that holds them: their end is cut, even once chosen.
export const cutChoices = (page) =>
    page.evaluate(() => {
        const context = document.createElement('canvas').getContext('2d');
        return [...document.querySelectorAll('select')]
            .filter((list) => list.checkVisibility())
            .flatMap((list) => {
                const style = getComputedStyle(list);
                context.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
                // The arrow of the list takes the width of two letters.
                const room = list.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight) - 18;
                return [...list.options]
                    .map((choice) => choice.text.trim())
                    .filter((choice) => context.measureText(choice).width > room);
            });
    });

// Texts of one line (an item of a list, a row) that cover each other, by pairs.
export const coveredTexts = (locator) =>
    locator.evaluateAll((lines) => {
        const boxes = (node) => {
            const range = document.createRange();
            range.selectNodeContents(node);
            return [...range.getClientRects()];
        };
        const meet = (a, b) =>
            a.right - b.left > 1 && b.right - a.left > 1 && a.bottom - b.top > 1 && b.bottom - a.top > 1;
        return lines.flatMap((line) =>
            [...line.children].flatMap((first, rank, all) =>
                all
                    .slice(rank + 1)
                    .filter((second) => boxes(first).some((a) => boxes(second).some((b) => meet(a, b))))
                    .map((second) => `${first.innerText} / ${second.innerText}`),
            ),
        );
    });
