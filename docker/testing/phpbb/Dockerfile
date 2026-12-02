# phpBB 3.3 on PHP 8.3 + Apache, for the Genesis E2E suite only.
# The Genesis extension needs phpBB >= 3.3.0 and PHP >= 8.3 (platforms/phpbb/genesis/ext.php). The release is
# pinned and its SHA-256 checked, so a new phpBB release cannot change the test environment unnoticed.
FROM php:8.3-apache

ARG PHPBB_VERSION=3.3.19
# https://download.phpbb.com/pub/release/3.3/<version>/phpBB-<version>.zip.sha256
ARG PHPBB_SHA256=1530e5cabf7ecc9ecfaed3fa13da79f9e8a514623beafababc8800b5ce966de9

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" gd zip intl mysqli pdo_mysql opcache; \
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

# The phpBB source is kept in /usr/src/phpbb; the provisioning script copies it into the (fresh) web root volume.
RUN set -eux; \
    curl -fsSL -o /tmp/phpbb.zip "https://download.phpbb.com/pub/release/3.3/${PHPBB_VERSION}/phpBB-${PHPBB_VERSION}.zip"; \
    echo "${PHPBB_SHA256}  /tmp/phpbb.zip" | sha256sum -c -; \
    unzip -q /tmp/phpbb.zip -d /usr/src; \
    mv /usr/src/phpBB3 /usr/src/phpbb; \
    rm /tmp/phpbb.zip

WORKDIR /var/www/html
