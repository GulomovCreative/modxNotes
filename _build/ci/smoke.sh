#!/usr/bin/env bash
#
# Smoke test of the release package on the stand (#36). Builds the package and
# 1.2.2-pl, the last release of 1.x, on modx2, then on each site: removes what
# "docker/modx.php link" registered and the component symlinks, installs
# 1.2.2-pl with notes, upgrades it to the zip and checks that the notes keep
# their order, colors and authors (smoke.php seed, upgraded), checks the installed elements and
# the policy, runs every processor as a user without permissions and as a member
# of Administrator, cancels actions by a plugin, checks the Manager Actions log
# and the snippet with sortby/sortdir (smoke.php), uninstalls both packages, and fails if core/cache/logs/error.log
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

# 1.2.2-pl is built by its own _build/build.php, which installs on the site it builds on unless told not to.
old=c081828144eb5133d4cdfbbbe72752af4e6c9bc6
old_src=_packages/modxnotes-1.2.2-pl-src
old_zip=_packages/modxnotes-1.2.2-pl.transport.zip
git cat-file -e "$old^{commit}" 2>/dev/null || git fetch -q --depth=1 origin "$old"
rm -rf "$old_src" "$old_zip"
mkdir -p "$old_src"
git archive "$old" | tar -x -C "$old_src"
sed -i "s/'install' => true/'install' => false/" "$old_src/_build/config.inc.php"
# Like build.sh: build.php may exit 0 on an error, so its output is checked, and a zip of an earlier run is removed first.
docker compose exec -T -u www-data modx2 rm -f /var/www/html/core/packages/modxnotes-1.2.2-pl.transport.zip
out="$(docker compose exec -T -u www-data modx2 php -r \
    "define('MODX_CORE_PATH', '/var/www/html/core/'); require '/extra/modxNotes/$old_src/_build/build.php';" 2>&1)" \
    && ! grep -q '(ERROR' <<<"$out" \
    && docker compose exec -T -u www-data modx2 cp /var/www/html/core/packages/modxnotes-1.2.2-pl.transport.zip /extra/modxNotes/_packages/ \
    || { echo "$out"; echo "Could not build 1.2.2-pl" >&2; exit 1; }
echo "== Built $old_zip"

log=/var/www/html/core/cache/logs/error.log
failed=0
for site in "$@"; do
    # Fails the run if core/cache/logs/error.log has an error or a warning, apart from the known ones and
    # the lines that match $1. The healthcheck of the stand opens /manager/ without Accept-Language,
    # and the login page of MODX 3 warns about it on every request.
    # No log file means no errors; a log that cannot be read fails the run.
    check_log() {
        errors=""
        if docker compose exec -T "$site" test -e "$log"; then
            errors="$(docker compose exec -T "$site" cat "$log")"
            errors="$(grep -v 'login.class.php : [0-9]*) PHP warning: Undefined array key "HTTP_ACCEPT_LANGUAGE"' <<<"$errors" || true)"
            # Uninstalling the policy template removes its permissions and policies with it, and then xPDO
            # warns that they are gone when it comes to them as related objects. The same for modxnotes_date_format
            # of 1.2.2-pl, which the upgrade to 2.1 removes (#29). Drops such entries whole.
            errors="$(awk '/^\[20[0-9][0-9]-/ { skip = /\(WARN .* Skipping (modAccess(Permission|Policy)|modSystemSetting) object \(data object does not exist/ } !skip' <<<"$errors")"
            if [ -n "${1:-}" ]; then
                errors="$(grep -v "$1" <<<"$errors" || true)"
            fi
        fi
        if [ -n "$errors" ]; then
            echo "FAIL $site: core/cache/logs/error.log is not empty:" >&2
            echo "$errors" >&2
            failed=1
        else
            echo "ok   $site: core/cache/logs/error.log is empty"
        fi
    }
    smoke() { docker compose exec -T -u www-data "$site" php /extra/modxNotes/_build/ci/smoke.php "$@"; }
    # docker/modx.php logs to its output: an error or a warning there (PHP notices are warnings) fails as well.
    install() {
        out="$(docker compose exec -T -u www-data "$site" php /extra/modxNotes/docker/modx.php install "/extra/modxNotes/$1" 2>&1)" \
            || { echo "$out"; exit 1; }
        echo "$out"
        # MODX 3 sometimes fails to cache a core lexicon topic while the healthcheck of the stand loads the same one.
        errors="$(grep -v '(WARN @ .*modCacheManager.php : [0-9]*) Error caching lexicon topic lexicon/[a-z-]*/core/' <<<"$out" || true)"
        if grep -q '(ERROR\|(WARN' <<<"$errors"; then
            echo "FAIL errors or warnings while installing $1" >&2
            failed=1
        fi
    }

    echo "== $site: clean"
    docker compose exec -T "$site" rm -f "$log"
    smoke clean
    docker compose exec -T "$site" rm -rf \
        /var/www/html/core/components/modxnotes /var/www/html/assets/components/modxnotes

    echo "== $site: 1.2.2-pl with notes"
    install "$old_zip"
    smoke seed || failed=1

    echo "== $site: upgrade to $signature"
    install "$zip"
    if ! grep -q 'Removed column rank' <<<"$out" || ! grep -q 'Kept column smoke_foreign' <<<"$out"; then
        echo "FAIL the upgrade did not log that it removed rank and kept smoke_foreign" >&2
        failed=1
    fi
    smoke upgraded || failed=1

    echo "== $site: processors and snippet"
    smoke check || failed=1

    echo "== $site: uninstall"
    smoke uninstall "$signature" || failed=1
    check_log
    docker compose exec -T "$site" rm -f "$log"

    # Uninstalling 2.0.0 brings back the elements of 1.2.2-pl, whose files 2.0.0 has removed already.
    echo "== $site: uninstall 1.2.2-pl"
    smoke uninstall modxnotes-1.2.2-pl || failed=1
    check_log '(ERROR @ .*[Vv]ehicle.*) Could not find files to remove\.$'
done
exit "$failed"
