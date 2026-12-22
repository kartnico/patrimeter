#!/bin/sh
# Builds the documentation into documentation/site/: the two twin sites (fr/ and en/, Zensical in strict mode: a
# broken link or anchor, or a missing image, makes the build fail), then the root (racine/) that opens the browser's
# language, points search engines to both sitemaps (robots.txt) and redirects the old addresses. Usage: sh documentation/build.sh; ZENSICAL names the command (by default
# "zensical", installed by pip install zensical); CAPTURE_PLACEHOLDERS=1 stands in for missing screenshots.
set -eu
cd "$(dirname "$0")"
zensical="${ZENSICAL:-zensical}"

sh prepare.sh
# Screenshots come from the "captures" CI job (playwright.captures.config.mjs), which the "documentation" job waits
# for in the full pipeline. Without them (merge requests, make docs), CAPTURE_PLACEHOLDERS=1 puts a blank image in
# place of each one that a page shows: Zensical reports missing images since 0.1.6, and the strict build must still
# check the links and anchors. Never on publication: ci/publish-github.sh requires the real screenshots, and the build
# then checks each one exists.
if [ "${CAPTURE_PLACEHOLDERS:-}" = 1 ]; then
    python3 - <<'PYPLACEHOLDERS'
import base64
import re
from pathlib import Path
blank = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR42mNgAAIAAAUAAen63NgAAAAASUVORK5CYII=')
folders = {(Path(lang) / 'captures').resolve() for lang in ('fr', 'en')}
count = 0
for page in [*Path('fr').rglob('*.md'), *Path('en').rglob('*.md')]:
    for target in re.findall(r'[^\s()<>"\'\[\]]*captures/[\w.-]+\.png', page.read_text(encoding='utf-8')):
        image = (page.parent / target).resolve()
        if image.parent in folders and not image.exists():
            image.write_bytes(blank)
            count += 1
print(f'Captures absentes : {count} images vides à leur place')
PYPLACEHOLDERS
fi
rm -rf site
# shellcheck disable=SC2086 # the command can have several words (python3 -m zensical).
$zensical build --clean --strict
# shellcheck disable=SC2086
$zensical build --clean --strict --config-file zensical.en.toml
cp racine/CNAME racine/index.html racine/langue.js racine/robots.txt site/
# Addresses without a language (up to 2.6.0): static pages redirect existing bookmarks to the French site.
python3 - site <<'PYREDIRECT'
from pathlib import Path
import os
import sys
from html import escape
site = Path(sys.argv[1])
for page in (site / 'fr').rglob('index.html'):
    path = page.relative_to(site / 'fr')
    if path.parts[0] not in {'demarrage-rapide', 'utilisation', 'exploitation', 'CHANGELOG', 'SECURITY'}:
        continue
    dest = site / path
    dest.parent.mkdir(parents=True, exist_ok=True)
    url = escape(os.path.relpath(page.parent, dest.parent) + '/', quote=True)
    dest.write_text(f'<!doctype html><html lang="fr"><title>Patrimeter</title>'
                    f'<meta http-equiv="refresh" content="0; url={url}"><a href="{url}">Documentation</a></html>')
PYREDIRECT
touch site/.nojekyll
echo 'Documentation construite : documentation/site/ (fr/, en/ et racine)'
