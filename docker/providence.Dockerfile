# CollectiveAccess Providence 2.0.11 (MARLA staff CMS)
# Build from collectiveaccess/ (never on the live host as :latest; see README):
#   podman build -t localhost/marla/collectiveaccess-providence:latest -f docker/providence.Dockerfile .
#
# PHP is pinned to 8.4: CollectiveAccess 2.0.11's composer.lock accepts 8.2-8.4 only
# (Ubuntu 22.04's 8.1 is too old, 26.04's 8.5 too new). The official image plus the
# standard extension installer gives exactly that version with the modules CA uses.

FROM docker.io/library/php:8.4-apache

ARG CA_VERSION=2.0.11
ENV DEBIAN_FRONTEND=noninteractive \
    CA_VERSION=${CA_VERSION} \
    TZ=America/Indiana/Indianapolis

COPY --from=docker.io/mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=docker.io/library/composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        imagemagick \
        ffmpeg \
        git \
        libimage-exiftool-perl \
        poppler-utils \
        unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions bcmath calendar exif gd gettext imagick intl mysqli opcache \
        pcntl pdo_mysql shmop sockets sysvmsg sysvsem sysvshm xsl zip \
    && a2enmod rewrite headers expires

RUN rm -rf /var/www/html \
    && curl -fsSL "https://github.com/collectiveaccess/providence/archive/refs/tags/${CA_VERSION}.tar.gz" -o /tmp/ca.tar.gz \
    && tar -xzf /tmp/ca.tar.gz -C /var/www \
    && mv "/var/www/providence-${CA_VERSION}" /var/www/html \
    && rm -f /tmp/ca.tar.gz \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --working-dir=/var/www/html --no-dev --optimize-autoloader --no-interaction

COPY docker/apache-ca.conf /etc/apache2/sites-available/000-default.conf
COPY docker/marla-performance.conf /etc/apache2/conf-available/marla-performance.conf
RUN a2enconf marla-performance
COPY docker/99-marla-collectiveaccess.ini /usr/local/etc/php/conf.d/99-marla-collectiveaccess.ini
COPY docker/patch_setup.php /tmp/patch_setup.php

# setup.php reads every database / site setting from the container environment.
RUN php /tmp/patch_setup.php /var/www/html/setup.php-dist /var/www/html/setup.php \
    && rm -f /tmp/patch_setup.php \
    && mkdir -p /var/www/html/app/conf/local /var/www/html/app/tmp /var/www/html/app/log /var/www/html/media \
    && chown -R www-data:www-data /var/www/html \
    && chmod +x /var/www/html/support/bin/caUtils

EXPOSE 80
CMD ["apache2-foreground"]
