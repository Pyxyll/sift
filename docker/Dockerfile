# syntax=docker/dockerfile:1

# PHP runtime shared by every stage: FrankenPHP (Caddy + PHP) with the
# extensions Laravel and Postgres need.
FROM dunglas/frankenphp:1-php8.4-bookworm AS base
RUN install-php-extensions pdo_pgsql intl zip bcmath pcntl opcache
# git builds Larkspur's demo repository, which the investigator reads with grep, blame and show.
RUN apt-get update && apt-get install -y --no-install-recommends git && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app

# Local development: the source is bind-mounted, so this stage only needs a
# user that matches the host's, to keep file ownership sane.
FROM base AS dev
ARG UID=1000
ARG GID=1000
RUN groupadd -g ${GID} app && useradd -u ${UID} -g ${GID} -m app
USER app
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

# Front-end build.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY vite.config.js tsconfig.json ./
RUN npm run build

# Production image: one image, three roles (web, worker, scheduler), picked
# with the ROLE environment variable. See docker/start.sh.
FROM base AS prod
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    SERVER_NAME=":8080" \
    XDG_CONFIG_HOME=/tmp/caddy-config \
    XDG_DATA_HOME=/tmp/caddy-data
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
 && rm -f public/hot .env \
 && mkdir -p /tmp/caddy-config /tmp/caddy-data \
 && chown -R www-data:www-data storage bootstrap/cache /tmp/caddy-config /tmp/caddy-data \
 && chmod +x docker/start.sh
USER www-data
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/up") === false ? 1 : 0);' || exit 1
CMD ["docker/start.sh"]
