#!/bin/sh
# Installs Composer (official phar) in a pinned version, whose checksum is verified.
# Downloaded by PHP itself (no need for curl); PHP must be installed.
# Usage: sh ci/install-composer.sh
set -eu

version=2.11.3
sha256=04f8b003da4e3a2459056591fbfebd02b4dc3e5adeb158616b90cf55a65113ec

# Already there with the expected checksum (CI image): nothing to download.
if [ -x /usr/local/bin/composer ] && echo "$sha256  /usr/local/bin/composer" | sha256sum -c - > /dev/null 2>&1; then
    composer --version --no-ansi | head -n 1
    exit 0
fi

php -r 'copy($argv[1], $argv[2]) || exit(1);' "https://getcomposer.org/download/$version/composer.phar" /usr/local/bin/composer
echo "$sha256  /usr/local/bin/composer" | sha256sum -c - > /dev/null
chmod 0755 /usr/local/bin/composer
composer --version --no-ansi | head -n 1
