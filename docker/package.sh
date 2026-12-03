#!/usr/bin/env bash
#
# Build the release package with _build/build.php on modx2 (PKG_DIST=1: the
# zip goes to _packages/ and is not installed) and install it on modx2 and
# modx3. Before installing, the component symlinks of each site are removed,
# so the site gets exactly the files from the package; a restart links the
# sources again: docker compose restart modx2 modx3
#
# Usage: docker/package.sh  (from the repository, with the stand running)

set -euo pipefail
cd "$(dirname "$0")/.."
# build.php exits 0 on some MODX fatals: only a zip newer than this marker counts.
marker="$(mktemp)"
trap 'code=$?; rm -f "$marker"; [ $code = 0 ] || echo "Failed. To link the sources again: docker compose restart modx2 modx3" >&2' EXIT

echo "== modx2: build"
docker compose exec -T -u www-data -e MODX_CORE_PATH=/var/www/html/core/ -e PKG_DIST=1 modx2 \
    php /extra/modxNotes/_build/build.php

zip="$(ls -t _packages/modxnotes-*.transport.zip | head -n 1)"
[ "$zip" -nt "$marker" ] || { echo "build.php wrote no new zip to _packages/, see above" >&2; exit 1; }
echo "== Built $zip"

for site in modx2 modx3; do
    echo "== $site: install"
    docker compose exec -T "$site" rm -rf \
        /var/www/html/core/components/modxnotes /var/www/html/assets/components/modxnotes
    docker compose exec -T -u www-data "$site" php /extra/modxNotes/docker/modx.php install "/extra/modxNotes/$zip"
done
