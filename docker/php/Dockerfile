# Image PHP-FPM de développement (exécute Composer, la console Symfony et PHPUnit).
# Aucun Node.js : les assets sont gérés par AssetMapper.
FROM php:8.5-fpm

ARG UID=1000
ARG GID=1000

# Bibliothèques système + outils (git/unzip pour Composer)
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    # OPcache est intégré à PHP depuis la 8.5 : ne pas l'installer comme extension
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql gd zip \
    && rm -rf /var/lib/apt/lists/*

# Composer copié depuis l'image officielle
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Configuration PHP de dev
COPY conf.d/ /usr/local/etc/php/conf.d/

# Utilisateur non-root aligné sur l'hôte (UID/GID paramétrables)
RUN (getent group "${GID}" >/dev/null || groupadd -g "${GID}" app) \
    && useradd -m -u "${UID}" -g "${GID}" -s /bin/bash app

# PHP-FPM tourne sous cet utilisateur (les fichiers créés appartiennent à l'hôte)
RUN sed -i 's/^user = .*/user = app/; s/^group = .*/group = '"$(getent group "${GID}" | cut -d: -f1)"'/' /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html

# Les commandes `docker compose exec php ...` (Composer, console) s'exécutent sous cet
# utilisateur : les fichiers générés n'appartiennent pas à root sur l'hôte.
USER app

EXPOSE 9000
CMD ["php-fpm"]
