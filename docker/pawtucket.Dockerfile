# CollectiveAccess Pawtucket2 2.0.11 (MARLA Public Catalog)
# Build from collectiveaccess/:
#   podman build -t localhost/marla/collectiveaccess-pawtucket:latest -f docker/pawtucket.Dockerfile .

FROM ubuntu:22.04

ARG PAWTUCKET_VERSION=2.0.11
ENV DEBIAN_FRONTEND=noninteractive \
    PAWTUCKET_VERSION=${PAWTUCKET_VERSION} \
    CA_THEME=marla \
    TZ=America/Indiana/Indianapolis

RUN apt-get update && apt-get install -y --no-install-recommends \
        apache2 \
        ca-certificates \
        composer \
        curl \
        imagemagick \
        php8.1 \
        php8.1-bcmath \
        php8.1-cli \
        php8.1-curl \
        php8.1-gd \
        php8.1-imagick \
        php8.1-intl \
        php8.1-mbstring \
        php8.1-mysql \
        php8.1-opcache \
        php8.1-xml \
        php8.1-xsl \
        php8.1-zip \
        libapache2-mod-php8.1 \
        unzip \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers expires

RUN rm -rf /var/www/html \
    && curl -fsSL "https://github.com/collectiveaccess/pawtucket2/archive/refs/tags/${PAWTUCKET_VERSION}.tar.gz" -o /tmp/pawtucket.tar.gz \
    && tar -xzf /tmp/pawtucket.tar.gz -C /var/www \
    && mv "/var/www/pawtucket2-${PAWTUCKET_VERSION}" /var/www/html \
    && rm -f /tmp/pawtucket.tar.gz \
    && if [ ! -f /var/www/html/vendor/autoload.php ]; then COMPOSER_ALLOW_SUPERUSER=1 composer install --working-dir=/var/www/html --no-dev --optimize-autoloader --no-interaction; fi

COPY docker/apache-ca.conf /etc/apache2/sites-available/000-default.conf
COPY docker/99-marla-collectiveaccess.ini /etc/php/8.1/apache2/conf.d/99-marla-collectiveaccess.ini
COPY docker/99-marla-collectiveaccess.ini /etc/php/8.1/cli/conf.d/99-marla-collectiveaccess.ini
COPY docker/patch_setup.php /tmp/patch_setup.php

RUN php /tmp/patch_setup.php /var/www/html/setup.php-dist /var/www/html/setup.php \
    && rm -f /tmp/patch_setup.php \
    && mkdir -p /var/www/html/app/conf/local /var/www/html/app/tmp /var/www/html/app/log /var/www/html/media /var/www/html/themes/marla \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80
CMD ["apachectl", "-D", "FOREGROUND"]
