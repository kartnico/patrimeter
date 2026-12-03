# Patrimeter website

[Français](README.md). Bilingual static website for Patrimeter, independent of the application.
Hugo 0.171.0 generates the pages from bilingual content and Go templates. Images and logos are served locally.
Technology logos are from Simple Icons 14 (CC0); trademarks belong to their respective owners.

## Build

```sh
sh ci/get-hugo.sh
HUGO=.tools/hugo sh build.sh
```

These Linux amd64 commands verify the generator checksum and require `curl` and `zip`.
On other platforms install the version in `.hugo-version` and run `sh build.sh`. Open `dist/index.html`.
Copy is in `content/`, templates in `layouts/` and screenshots in `static/assets/`.
Changes on the default branch publish `dist/` to **GitLab Pages**. Find the URL under **Deploy → Pages**
or in the `pages` job log.
