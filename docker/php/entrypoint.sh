#!/bin/bash
set -euo pipefail

root=/var/www/html

# Give the site to www-data. -h: the component symlinks point into the
# repository, which belongs to the host user.
own_site() {
    find "$root" -xdev -exec chown -h www-data:www-data {} +
}

# Run Apache and MODX as the owner of the repository, so files MODX writes
# into it (generated model, _packages/) stay editable on the host.
if [ "$(id -u www-data)" != "${HOST_UID}" ]; then
    groupmod -o -g "${HOST_GID}" www-data
    usermod -o -u "${HOST_UID}" www-data
    own_site
fi

# .htaccess is written last, so an interrupted copy is redone.
if [ ! -f "$root/.htaccess" ]; then
    echo "[modxnotes] Copying MODX into the site volume"
    cp -a /usr/src/modx/. "$root/"
    cp "$root/ht.access" "$root/.htaccess"
fi

# Escape a value for the setup XML.
xml() { printf '%s' "$1" | sed -e 's/&/\&amp;/g' -e 's/</\&lt;/g' -e 's/>/\&gt;/g'; }

# The installer removes setup/ only on success, so a failed or interrupted
# install runs again on the next start.
if [ -d "$root/setup" ]; then
    echo "[modxnotes] Waiting for MySQL at ${DB_HOST}"
    for i in $(seq 1 60); do
        # shellcheck disable=SC2016 # PHP code, not shell
        php -r 'new PDO("mysql:host=" . getenv("DB_HOST") . ";dbname=" . getenv("DB_NAME"), getenv("DB_USER"), getenv("DB_PASSWORD"));' 2>/dev/null && break
        [ "$i" = 60 ] && { echo "[modxnotes] MySQL is not reachable" >&2; exit 1; }
        sleep 2
    done

    echo "[modxnotes] Installing MODX (PHP $(php -r 'echo PHP_VERSION;'))"
    config="$(mktemp)"
    cat > "$config" <<XML
<modx>
    <database_type>mysql</database_type>
    <database_server>$(xml "$DB_HOST")</database_server>
    <database>$(xml "$DB_NAME")</database>
    <database_user>$(xml "$DB_USER")</database_user>
    <database_password>$(xml "$DB_PASSWORD")</database_password>
    <database_connection_charset>utf8mb4</database_connection_charset>
    <database_charset>utf8mb4</database_charset>
    <database_collation>utf8mb4_general_ci</database_collation>
    <table_prefix>modx_</table_prefix>
    <https_port>443</https_port>
    <http_host>$(xml "$MODX_HTTP_HOST")</http_host>
    <cache_disabled>0</cache_disabled>
    <inplace>1</inplace>
    <unpacked>0</unpacked>
    <language>ru</language>
    <cmsadmin>$(xml "$MODX_ADMIN_USER")</cmsadmin>
    <cmspassword>$(xml "$MODX_ADMIN_PASSWORD")</cmspassword>
    <cmsadminemail>admin@example.com</cmsadminemail>
    <core_path>$root/core/</core_path>
    <context_mgr_path>$root/manager/</context_mgr_path>
    <context_mgr_url>/manager/</context_mgr_url>
    <context_connectors_path>$root/connectors/</context_connectors_path>
    <context_connectors_url>/connectors/</context_connectors_url>
    <context_web_path>$root/</context_web_path>
    <context_web_url>/</context_web_url>
    <remove_setup_directory>1</remove_setup_directory>
</modx>
XML
    chown www-data "$config"
    own_site
    # It also exits 0 on some failures: setup/ is what tells.
    su -s /bin/bash www-data -c "cd $root && php setup/index.php --installmode=new --config=$config" || true
    rm -f "$config"
    if [ -d "$root/setup" ]; then
        echo "[modxnotes] MODX setup failed, see above. Start over with: docker compose down -v" >&2
        exit 1
    fi
fi

# Point the component directories at the repository. A real directory here is
# a copy left by a transport install (docker/package.sh): it is replaced.
for dir in core/components/modxnotes assets/components/modxnotes; do
    [ -L "$root/$dir" ] || rm -rf "${root:?}/$dir"
    ln -sfn "/extra/modxNotes/$dir" "$root/$dir"
    chown -h www-data:www-data "$root/$dir"
done
su -s /bin/bash www-data -c "php /extra/modxNotes/docker/modx.php link"

echo "[modxnotes] Manager: http://${MODX_HTTP_HOST}/manager/ (${MODX_ADMIN_USER})"
exec "$@"
