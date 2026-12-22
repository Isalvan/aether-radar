FROM node:24-alpine AS web
WORKDIR /web
COPY web/package.json web/package-lock.json ./
RUN npm ci
COPY web/ ./
RUN npm run build

FROM dunglas/frankenphp:1-php8.5-alpine
RUN install-php-extensions @composer pdo_pgsql opcache pcntl
ENV APP_ENV=prod APP_DEBUG=0 COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app/api
COPY api/composer.json api/composer.lock api/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY api/ ./
RUN composer dump-autoload --classmap-authoritative --no-dev \
    && APP_SECRET=solo-para-compilar php bin/console cache:warmup \
    && APP_SECRET=solo-para-compilar php bin/console assets:install public \
    && adduser -D -u 1000 radar \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R radar var /data /config
COPY --from=web /web/dist /srv/web
COPY deploy/Caddyfile /etc/frankenphp/Caddyfile
USER radar
EXPOSE 8080
HEALTHCHECK --interval=60s --timeout=5s --start-period=20s CMD wget -qO- http://127.0.0.1:8080/healthz || exit 1
