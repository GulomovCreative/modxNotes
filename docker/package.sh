#!/usr/bin/env bash
#
# Build the transport package with _build/build.php on modx2 (it installs it
# there itself) and install the same zip on modx3. The zip is kept in
# _packages/. Before installing, the component symlinks of each site are
# removed, so the site gets exactly the files from the package; a restart
# links the sources again: docker compose restart modx2 modx3
#
# Usage: docker/package.sh  (from the repository, with the stand running)

set -euo pipefail
cd "$(dirname "$0")/.."
trap '[ $? = 0 ] || echo "Failed. To link the sources again: docker compose restart modx2 modx3" >&2' EXIT

drop_links() {
    docker compose exec -T "$1" rm -rf \
        /var/www/html/core/components/modxnotes /var/www/html/assets/components/modxnotes
}

echo "== modx2: build and install"
drop_links modx2
# build.php finds MODX by walking up from _build/; /extra/modxNotes is outside the site.
docker compose exec -T -u www-data modx2 php -r \
    'define("MODX_CORE_PATH", "/var/www/html/core/"); require "/extra/modxNotes/_build/build.php";'

docker compose exec -T modx2 test -d /var/www/html/core/components/modxnotes \
    || { echo "modx2: the package was not built or installed, see above" >&2; exit 1; }

zip="$(docker compose exec -T modx2 sh -c 'ls -t /var/www/html/core/packages/modxnotes-*.transport.zip | head -n 1')"
docker compose exec -T -u www-data modx2 sh -c "mkdir -p /extra/modxNotes/_packages && cp '$zip' /extra/modxNotes/_packages/"
zip="/extra/modxNotes/_packages/$(basename "$zip")"
echo "== Built $zip"

echo "== modx3: install"
drop_links modx3
docker compose exec -T -u www-data modx3 php /extra/modxNotes/docker/modx.php install "$zip"
