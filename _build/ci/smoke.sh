#!/usr/bin/env bash
#
# Smoke test of the release package on the stand (#36). Builds the package on
# modx2, then on each site: removes what "docker/modx.php link" registered and
# the component symlinks, installs the zip, runs every processor as the manager
# admin and the snippet with sortby/sortdir (smoke.php), uninstalls the
# package, and fails if core/cache/logs/error.log got an error meanwhile.
#
# Usage: _build/ci/smoke.sh [modx2] [modx3]  (default: both; the sites must be up)
# The notes table of each site must be empty. Afterwards the sites have no
# modxNotes; to link the sources again: docker compose restart modx2 modx3

set -euo pipefail
cd "$(dirname "$0")/../.."
[ $# -gt 0 ] || set -- modx2 modx3
trap 'echo "To link the sources again: docker compose restart $*" >&2' EXIT

zip="$(_build/ci/build.sh)"
signature="$(basename "$zip" .transport.zip)"
echo "== Built $zip"

log=/var/www/html/core/cache/logs/error.log
failed=0
for site in "$@"; do
    smoke() { docker compose exec -T -u www-data "$site" php /extra/modxNotes/_build/ci/smoke.php "$@"; }

    echo "== $site: clean install"
    smoke clean
    docker compose exec -T "$site" rm -rf "$log" \
        /var/www/html/core/components/modxnotes /var/www/html/assets/components/modxnotes
    # упрощение: обновление с modxnotes-1.2.1-pl (порядок, цвета и авторы заметок на месте) не проверяется;
    # вернуться, когда #18 и #20 определят, во что 1.2.1 обновляется на MODX 3
    echo "skip upgrade from 1.2.1-pl"
    # docker/modx.php logs to its output: an error there fails the install as well.
    out="$(docker compose exec -T -u www-data "$site" php /extra/modxNotes/docker/modx.php install "/extra/modxNotes/$zip" 2>&1)" \
        || { echo "$out"; exit 1; }
    echo "$out"
    if grep -q '(ERROR' <<<"$out"; then
        echo "FAIL errors while installing" >&2
        failed=1
    fi

    echo "== $site: processors and snippet"
    smoke check || failed=1

    echo "== $site: uninstall"
    smoke uninstall "$signature" || failed=1

    # The healthcheck of the stand opens /manager/ without Accept-Language,
    # and the login page of MODX 3 warns about it on every request.
    errors="$(docker compose exec -T "$site" cat "$log" 2>/dev/null \
        | grep -v 'login.class.php : [0-9]*) PHP warning: Undefined array key "HTTP_ACCEPT_LANGUAGE"' || true)"
    if [ -n "$errors" ]; then
        echo "FAIL $site: core/cache/logs/error.log is not empty:" >&2
        echo "$errors" >&2
        failed=1
    else
        echo "ok   $site: core/cache/logs/error.log is empty"
    fi
done
exit "$failed"
