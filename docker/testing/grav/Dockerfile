# Grav 1.7 (with the Admin plugin) on PHP 8.3 + Apache, for the Genesis E2E suite only.
# Genesis targets Grav 1.7 (platforms/grav/genesis/blueprints.yaml: grav >=1.7.48, admin >=1.10.48),
# so the version is pinned to the maintained 1.7 line instead of "latest" (2.x).
FROM php:8.3-apache

ARG GRAV_VERSION=1.7.53.12

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev libyaml-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" gd zip intl opcache; \
    pecl install apcu yaml; \
    docker-php-ext-enable apcu yaml; \
    a2enmod rewrite expires headers; \
    rm -rf /var/lib/apt/lists/*

RUN { \
      echo 'memory_limit=512M'; \
      echo 'upload_max_filesize=64M'; \
      echo 'post_max_size=64M'; \
      echo 'max_execution_time=120'; \
      echo 'opcache.validate_timestamps=1'; \
      echo 'opcache.revalidate_freq=0'; \
    } > /usr/local/etc/php/conf.d/genesis-e2e.ini; \
    printf '<Directory /var/www/html>\n    AllowOverride All\n</Directory>\n' > /etc/apache2/conf-enabled/genesis-e2e.conf

# The Grav source is kept in /usr/src/grav; the provisioning script copies it into the (fresh) web root volume.
RUN set -eux; \
    curl -fsSL -o /tmp/grav.zip "https://github.com/getgrav/grav/releases/download/${GRAV_VERSION}/grav-admin-v${GRAV_VERSION}.zip"; \
    unzip -q /tmp/grav.zip -d /usr/src; \
    mv /usr/src/grav-admin /usr/src/grav; \
    rm /tmp/grav.zip

WORKDIR /var/www/html
