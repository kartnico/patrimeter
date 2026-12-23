// Icons of the installed application (assets/pwa), drawn from the two triangles of public/favicon.svg on a white tile.
// To run again if the logo changes: node tools/app-icons.mjs. The icons named by the manifest carry the hash of their
// content (".digested", which AssetMapper keeps as is): the manifest stays a plain file, and the browser never keeps an
// old icon.
import { createHash } from 'node:crypto';
import { readFile, readdir, rm, writeFile } from 'node:fs/promises';
import { chromium } from '@playwright/test';

const folder = new URL('../assets/pwa/', import.meta.url);
const manifestFile = new URL('manifest.json', folder);
const favicon = await readFile(new URL('../public/favicon.svg', import.meta.url), 'utf8');
const logo = favicon.replace(/^<svg[^>]*>|<\/svg>\s*$/g, '');

// Out of 512: rounded corners of the tile (none where the phone cuts the icon itself), and size of the logo. The
// "maskable" one keeps it in the central circle that no phone cuts (radius of 40 %).
const icons = [
    { name: 'icon-192', size: 192, radius: 112, scale: 12.5, purpose: 'any' },
    { name: 'icon-512', size: 512, radius: 112, scale: 12.5, purpose: 'any' },
    { name: 'icon-maskable-512', size: 512, radius: 0, scale: 11, purpose: 'maskable' },
    { name: 'apple-touch-icon', size: 180, radius: 0, scale: 12 },
];

const browser = await chromium.launch(
    process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH, args: ['--no-sandbox'] } : {},
);
const page = await browser.newPage();
for (const file of await readdir(folder)) {
    if (file.endsWith('.png')) {
        await rm(new URL(file, folder));
    }
}
const manifest = JSON.parse(await readFile(manifestFile, 'utf8'));
manifest.icons = [];
for (const { name, size, radius, scale, purpose } of icons) {
    await page.setViewportSize({ width: size, height: size });
    // The logo is centred a little above its middle: a triangle looks lower than it is.
    await page.setContent(`<body style="margin:0"><svg xmlns="http://www.w3.org/2000/svg" style="display:block"
        width="${size}" height="${size}" viewBox="0 0 512 512"><rect width="512" height="512" rx="${radius}" fill="#fff"/>
        <g transform="translate(256 256) scale(${scale}) translate(-16 -17)">${logo}</g></svg></body>`);
    const png = await page.screenshot({ omitBackground: true });
    const hash = createHash('sha256').update(png).digest('hex').slice(0, 12);
    const file = purpose ? `${name}-${hash}.digested.png` : `${name}.png`;
    await writeFile(new URL(file, folder), png);
    if (purpose) {
        manifest.icons.push({ src: file, sizes: `${size}x${size}`, type: 'image/png', purpose });
    }
}
await browser.close();
await writeFile(manifestFile, `${JSON.stringify(manifest, null, 4)}\n`);
