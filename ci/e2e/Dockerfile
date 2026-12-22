# CI image of the Playwright jobs (job "ci-e2e-image", docs/ci.md): the Node image of the CI, with PHP from Ondřej
# Surý's repository to serve the application (ci/install-php.sh), and the Debian packages that Chromium needs, those of
# "npx playwright install-deps chromium" on Debian 13: installed in each job, PHP and these packages took fourteen
# minutes on the runner's disk. The browser itself stays in the cache of the jobs: its version follows
# package-lock.json. Never used in production. The job gives NODE_IMAGE and PHP_VERSION, those of .gitlab-ci.yml. The
# default of NODE_IMAGE is the same image, updated with it by Renovate (CiImagesTest): OpenSSF Scorecard reads a base
# image pinned by digest.
ARG NODE_IMAGE=public.ecr.aws/docker/library/node:26-trixie-slim@sha256:d1bc497dd8ceb2b022365a924f667bca16d1cfe64079911ede70f426a8346818
FROM ${NODE_IMAGE}
ARG PHP_VERSION
LABEL org.opencontainers.image.title="Patrimeter CI end-to-end" \
      org.opencontainers.image.source="https://gitlab.example.org/kartzone/patrimeter" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.version="ci"

COPY ci/install-php.sh ci/debsuryorg-archive-keyring.gpg /opt/patrimeter-ci/

# OPcache is a package up to PHP 8.4 only: from 8.5 on, it is part of PHP itself.
RUN set -eu; \
    opcache="$(case "$PHP_VERSION" in 8.3|8.4) echo "php$PHP_VERSION-opcache" ;; esac)"; \
    sh /opt/patrimeter-ci/install-php.sh "$PHP_VERSION" ${opcache:+"$opcache"} \
        xvfb fonts-noto-color-emoji fonts-unifont libfontconfig1 libfreetype6 xfonts-scalable fonts-liberation \
        fonts-ipafont-gothic fonts-wqy-zenhei fonts-tlwg-loma-otf fonts-freefont-ttf \
        libasound2t64 libatk-bridge2.0-0t64 libatk1.0-0t64 libatspi2.0-0t64 libcairo2 libcups2t64 libdbus-1-3 \
        libdrm2 libgbm1 libglib2.0-0t64 libnspr4 libnss3 libpango-1.0-0 libx11-6 libxcb1 libxcomposite1 \
        libxdamage1 libxext6 libxfixes3 libxkbcommon0 libxrandr2; \
    rm -rf /var/lib/apt/lists/* /.cache /etc/dpkg/dpkg.cfg.d/02-ci-unsafe-io
