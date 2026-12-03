#!/usr/bin/env bash
#
# Build the release package on modx2 of the stand (PKG_DIST=1: into _packages/,
# not installed) and print the path of the zip.
#
# Usage: _build/ci/build.sh  (with modx2 running: docker compose up -d --wait modx2)

set -euo pipefail
cd "$(dirname "$0")/../.."
# build.php exits 0 on some MODX fatals: only a zip newer than this marker counts.
marker="$(mktemp)"
trap 'rm -f "$marker"' EXIT

out="$(docker compose exec -T -u www-data -e MODX_CORE_PATH=/var/www/html/core/ -e PKG_DIST=1 modx2 \
    php /extra/modxNotes/_build/build.php 2>&1)" || { echo "$out" >&2; exit 1; }
echo "$out" >&2
# build.php logs a part it could not package and goes on.
if grep -q '(ERROR' <<<"$out"; then
    echo "build.php reported errors, see above" >&2
    exit 1
fi

zip="$(ls -t _packages/modxnotes-*.transport.zip 2>/dev/null | head -n 1)"
[ -n "$zip" ] && [ "$zip" -nt "$marker" ] || { echo "build.php wrote no new zip to _packages/, see above" >&2; exit 1; }
echo "$zip"
