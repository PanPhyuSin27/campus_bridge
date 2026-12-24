FROM dunglas/frankenphp:1-php8.4

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

RUN install-php-extensions \
    pdo_mysql \
    gd \
    zip \
    intl \
    bcmath \
    pcntl \
    exif \
    opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_PROCESS_TIMEOUT=600

WORKDIR /app

# GitHub's zipball API intermittently returns 5xx; retry so one bad response doesn't fail the build.
COPY composer.json composer.lock ./
RUN for attempt in 1 2 3; do \
        composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist --no-progress && break; \
        if [ "$attempt" = 3 ]; then exit 1; fi; \
        echo "composer install failed (attempt $attempt), retrying in 10s..."; sleep 10; \
    done

COPY . .

RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 8080

# Config is cached at start-up because Railway variables are only available at runtime.
# The Reverb service overrides this with its own start command.
CMD ["sh", "-c", "if [ \"$DB_CONNECTION\" != mysql ] && [ \"$DB_CONNECTION\" != mariadb ]; then echo 'DB_CONNECTION must be mysql or mariadb (set the DB_* variables on this Railway service).' >&2; exit 1; fi && php artisan config:cache && php artisan route:cache && php artisan migrate --force && exec frankenphp php-server --root public/ --listen :${PORT:-8080}"]
