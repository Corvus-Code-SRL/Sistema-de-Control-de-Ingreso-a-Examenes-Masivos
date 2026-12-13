# Mantener las versiones documentadas en el README; los lockfiles no se modifican.
ARG PHP_TAG=8.0.30-apache-bullseye
ARG NODE_TAG=22.23.2-bookworm-slim
ARG COMPOSER_TAG=2.9
# El cliente PostgreSQL (pg_dump/pg_restore) se instala desde PGDG; no depende de POSTGRES_TAG.
ARG PG_CLIENT_MAJOR=18

FROM composer:${COMPOSER_TAG} AS composer_bin
RUN composer self-update 2.9.6

FROM node:${NODE_TAG} AS frontend_build
WORKDIR /build/frontend
RUN test "$(node --version)" = v22.23.2 \
    && test "$(npm --version)" = 10.9.8
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
# Vite incorpora estos valores al JavaScript al compilar. Los intervalos tienen los mismos valores por
# defecto que frontend/src/config/env.ts; el correo de soporte vacío oculta los enlaces de contacto.
ARG VITE_API_URL
ARG VITE_ATTENDANCE_POLL_INTERVAL_MS=10000
ARG VITE_EXAM_SCHEDULE_POLL_ACTIVE_MS=3000
ARG VITE_EXAM_SCHEDULE_POLL_INACTIVE_MS=15000
ARG VITE_SUPPORT_EMAIL=
ENV VITE_API_URL=${VITE_API_URL} \
    VITE_ATTENDANCE_POLL_INTERVAL_MS=${VITE_ATTENDANCE_POLL_INTERVAL_MS} \
    VITE_EXAM_SCHEDULE_POLL_ACTIVE_MS=${VITE_EXAM_SCHEDULE_POLL_ACTIVE_MS} \
    VITE_EXAM_SCHEDULE_POLL_INACTIVE_MS=${VITE_EXAM_SCHEDULE_POLL_INACTIVE_MS} \
    VITE_SUPPORT_EMAIL=${VITE_SUPPORT_EMAIL}
RUN test -n "$VITE_API_URL" && npm run build

FROM php:${PHP_TAG} AS app
WORKDIR /var/www/sciem/backend
ENV COMPOSER_ALLOW_SUPERUSER=1

# La base PHP 8.0.30 es Debian Bullseye. Los paquetes apt se instalan
# dentro de la imagen, independientemente del SO del servidor Docker.
RUN sed -i 's#deb.debian.org/debian-security#archive.debian.org/debian-security#g; s#deb.debian.org/debian#archive.debian.org/debian#g; /bullseye-updates/d' /etc/apt/sources.list \
    && apt-get -o Acquire::Check-Valid-Until=false update \
    && apt-get install -y --no-install-recommends \
      apache2=2.4.62-1~deb11u1 apache2-bin=2.4.62-1~deb11u1 \
      apache2-data=2.4.62-1~deb11u1 apache2-utils=2.4.62-1~deb11u1 \
      libpq-dev libzip-dev libpng-dev libonig-dev \
      libjpeg62-turbo-dev libfreetype6-dev unzip gosu \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
      pdo_pgsql pgsql mbstring bcmath zip gd opcache exif \
    && php -r 'if (!(gd_info()["JPEG Support"] ?? false)) { fwrite(STDERR, "GD requiere soporte JPEG\\n"); exit(1); }' \
    && php -r 'if (!function_exists("exif_read_data")) { fwrite(STDERR, "Falta la extension exif\\n"); exit(1); }' \
    && a2enmod rewrite headers \
    && test "$(apache2 -v | sed -n 's#Server version: Apache/\([^ ]*\).*#\1#p')" = 2.4.62 \
    && rm -rf /var/lib/apt/lists/*

# El Compose de desarrollo usa phpredis 6.0.2; mantener el mismo cliente.
RUN pecl install redis-6.0.2 \
    && docker-php-ext-enable redis \
    && php --ri redis | grep -F "Version => 6.0.2" \
    && rm -rf /tmp/pear

# pg_dump/pg_restore deben ser de una version igual o mayor que la del servidor (hoy PostgreSQL 18; un
# pg_dump 18 tambien respalda servidores anteriores). Se instalan desde el repositorio oficial PGDG,
# fijados a la version mayor ${PG_CLIENT_MAJOR}. bullseye ya no esta en apt.postgresql.org: su
# paquete vive en apt-archive.postgresql.org. /usr/local/bin precede a /usr/bin en el PATH.
ARG PG_CLIENT_MAJOR
RUN curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc -o /usr/share/keyrings/pgdg.asc     && echo 'deb [signed-by=/usr/share/keyrings/pgdg.asc] https://apt-archive.postgresql.org/pub/repos/apt bullseye-pgdg main'        > /etc/apt/sources.list.d/pgdg.list     && apt-get -o Acquire::Check-Valid-Until=false update     && apt-get install -y --no-install-recommends "postgresql-client-${PG_CLIENT_MAJOR}"     && ln -s "/usr/lib/postgresql/${PG_CLIENT_MAJOR}/bin/pg_dump" /usr/local/bin/pg_dump     && ln -s "/usr/lib/postgresql/${PG_CLIENT_MAJOR}/bin/pg_restore" /usr/local/bin/pg_restore     && pg_dump --version | grep -F "(PostgreSQL) ${PG_CLIENT_MAJOR}."     && pg_restore --version | grep -F "(PostgreSQL) ${PG_CLIENT_MAJOR}."     && rm -rf /var/lib/apt/lists/*

COPY --from=composer_bin /usr/bin/composer /usr/local/bin/composer
RUN composer --version | grep -F '2.9.6'
COPY backend/ ./
RUN mkdir -p storage/app/evidencias/reportes storage/app/public \
      storage/framework/cache/data storage/framework/sessions \
      storage/framework/views storage/logs bootstrap/cache \
    && composer install --no-dev --prefer-dist --no-interaction \
      --optimize-autoloader --no-scripts \
    && php artisan package:discover --ansi \
    && composer check-platform-reqs --no-dev \
    && chown -R www-data:www-data storage bootstrap/cache

COPY --from=frontend_build /build/frontend/dist/ ./public/
COPY deployment/docker/apache/sciem.conf \
     /etc/apache2/sites-available/000-default.conf
COPY deployment/docker/apache/mpm-prefork.conf \
     /etc/apache2/mods-available/mpm_prefork.conf
COPY deployment/docker/apache/php-production.ini \
     /usr/local/etc/php/conf.d/sciem-production.ini
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY deployment/docker/scripts/bootstrap-admin.php /usr/local/lib/sciem/bootstrap-admin.php
COPY deployment/docker/scripts/db-state.php /usr/local/lib/sciem/db-state.php
COPY deployment/docker/scripts/init-app.sh /usr/local/bin/sciem-init-app
COPY deployment/docker/scripts/entrypoint.sh /usr/local/bin/sciem-start
RUN chmod 0755 /usr/local/bin/sciem-init-app /usr/local/bin/sciem-start

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/sciem-start"]
CMD ["apache2-foreground"]
