#!/usr/bin/env bash
#
# Smoke test of the release package on the stand (#36). Builds the package on
# modx2, then on each site: removes what "docker/modx.php link" registered and
# the component symlinks, installs the zip, checks the installed elements and
# the policy, runs every processor as a user without permissions and as a member
# of Administrator, cancels actions by a plugin, checks the Manager Actions log
# and the snippet with sortby/sortdir (smoke.php), uninstalls the package, and fails if core/cache/logs/error.log
# got an error or a warning meanwhile.
#
# Usage: _build/ci/smoke.sh [modx2] [modx3]  (default: both; the named sites
# and modx2, where the package is built, must be up)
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
    docker compose exec -T "$site" rm -f "$log"
    smoke clean
    docker compose exec -T "$site" rm -rf \
        /var/www/html/core/components/modxnotes /var/www/html/assets/components/modxnotes
    # упрощение: обновление с modxnotes-1.2.1-pl (порядок, цвета и авторы заметок на месте) не проверяется;
    # вернуться, когда #18 и #20 определят, во что 1.2.1 обновляется на MODX 3
    echo "skip upgrade from 1.2.1-pl"
    # docker/modx.php logs to its output: an error or a warning there (PHP notices are warnings) fails as well.
    out="$(docker compose exec -T -u www-data "$site" php /extra/modxNotes/docker/modx.php install "/extra/modxNotes/$zip" 2>&1)" \
        || { echo "$out"; exit 1; }
    echo "$out"
    if grep -q '(ERROR\|(WARN' <<<"$out"; then
        echo "FAIL errors or warnings while installing" >&2
        failed=1
    fi

    echo "== $site: processors and snippet"
    smoke check || failed=1

    echo "== $site: uninstall"
    smoke uninstall "$signature" || failed=1

    # The healthcheck of the stand opens /manager/ without Accept-Language,
    # and the login page of MODX 3 warns about it on every request.
    # No log file means no errors; a log that cannot be read fails the run.
    errors=""
    if docker compose exec -T "$site" test -e "$log"; then
        errors="$(docker compose exec -T "$site" cat "$log")"
        errors="$(grep -v 'login.class.php : [0-9]*) PHP warning: Undefined array key "HTTP_ACCEPT_LANGUAGE"' <<<"$errors" || true)"
        # Uninstalling the policy template removes its permissions and policies with it, and then xPDO
        # warns that they are gone when it comes to them as related objects. Drops such entries whole.
        errors="$(awk '/^\[20[0-9][0-9]-/ { skip = /\(WARN .* Skipping modAccess(Permission|Policy) object \(data object does not exist/ } !skip' <<<"$errors")"
    fi
    if [ -n "$errors" ]; then
        echo "FAIL $site: core/cache/logs/error.log is not empty:" >&2
        echo "$errors" >&2
        failed=1
    else
        echo "ok   $site: core/cache/logs/error.log is empty"
    fi
done
exit "$failed"
