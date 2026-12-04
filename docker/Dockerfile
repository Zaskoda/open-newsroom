# Open Newsroom: one Dockerfile, two images (compose.yaml builds both).
#   target app  PHP-FPM with the code, its dependencies and the built front end (also runs the scheduler and the queue)
#   target web  nginx with the public folder, in front of app

# --- build: PHP (the front end's route helpers come from artisan) and Node, together --------------------------------
FROM php:8.5-cli-bookworm AS build
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions && install-php-extensions intl bcmath zip pcntl && apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/corepack/dist/corepack.js /usr/local/bin/corepack && corepack enable
WORKDIR /src
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY package.json pnpm-lock.yaml ./
RUN pnpm install --frozen-lockfile
COPY . .
RUN composer dump-autoload --optimize --no-dev && cp .env.example .env && php artisan key:generate --force \
 && pnpm run build && rm -rf node_modules .env

# --- app: PHP-FPM ---------------------------------------------------------------------------------------------------
FROM php:8.5-fpm-bookworm AS app
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions && install-php-extensions intl bcmath zip pcntl opcache pdo_mysql pdo_pgsql && apt-get update && apt-get install -y --no-install-recommends sqlite3 \
 && rm -rf /var/lib/apt/lists/*
COPY docker/php.ini /usr/local/etc/php/conf.d/newsroom.ini
WORKDIR /var/www/html
COPY --from=build --chown=www-data:www-data /src /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/newsroom-entrypoint
# the base image's folder is sticky and world-writable, which stops even root writing the mounted .env (protected_regular)
RUN chmod +x /usr/local/bin/newsroom-entrypoint && chmod 0755 /var/www/html
ENTRYPOINT ["newsroom-entrypoint"]
CMD ["php-fpm"]

# --- web: nginx -----------------------------------------------------------------------------------------------------
FROM nginx:alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /src/public /var/www/html/public
