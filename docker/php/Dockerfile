ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-apache

ARG MODX_VERSION

# The PHP 7.4 image is based on Debian 11, which is past EOL: its security
# suite is gone from the mirrors and apt-get update fails. Use the archive.
RUN set -eux; \
    . /etc/os-release; \
    if [ "${VERSION_CODENAME}" = bullseye ]; then \
        sed -i \
            -e '/-security/d' \
            -e 's|http://deb.debian.org/debian|http://archive.debian.org/debian|g' \
            /etc/apt/sources.list; \
        echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99no-valid-until; \
    fi

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        ca-certificates curl libfreetype6-dev libjpeg62-turbo-dev libpng-dev libzip-dev unzip; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" gd opcache pdo_mysql zip; \
    rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite headers

COPY php/php.ini /usr/local/etc/php/conf.d/zz-modxnotes.ini
COPY php/vhost.conf /etc/apache2/sites-available/000-default.conf

# MODX is baked into the image and copied into the site volume on first start,
# so "docker compose down -v" gives a clean site without a new download.
# modx.com refuses the default curl user agent.
RUN set -eux; \
    curl -fsSL --retry 3 \
        -A "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36" \
        -o /tmp/modx.zip "https://modx.com/download/direct/modx-${MODX_VERSION}.zip"; \
    unzip -q /tmp/modx.zip -d /tmp/modx; \
    mv "/tmp/modx/modx-${MODX_VERSION}" /usr/src/modx; \
    rm -rf /tmp/modx /tmp/modx.zip

# The repository is mounted at /extra/modxNotes. connector.php looks for
# config.core.php in the repository root or one level above it.
RUN mkdir /extra && ln -s /var/www/html/config.core.php /extra/config.core.php

COPY php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["apache2-foreground"]
