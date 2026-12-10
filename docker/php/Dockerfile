# Image PHP-FPM de dev (Symfony 7.4, AssetMapper : aucun Node.js)
FROM php:8.5-fpm

# Composer depuis l'image officielle
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Outils système et bibliothèques nécessaires aux extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev \
    && rm -rf /var/lib/apt/lists/*

# Extensions PHP : intl, pdo_mysql, gd (Liip Imagine), zip ; opcache est intégré à PHP 8.5
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql gd zip

# Réglages PHP de dev
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

# UID/GID de l'hôte pour éviter des fichiers root dans le dépôt
ARG UID=1000
ARG GID=1000
RUN (getent group "${GID}" >/dev/null || groupadd -g "${GID}" app) \
    && useradd -m -u "${UID}" -g "${GID}" -s /bin/bash app \
    && mkdir -p /var/www/app && chown "${UID}:${GID}" /var/www/app

# Le conteneur (php-fpm, exec composer/console) tourne directement avec cet utilisateur
USER app
ENV COMPOSER_HOME=/home/app/.composer
WORKDIR /var/www/app
