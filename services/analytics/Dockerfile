# Build context is services/ (set by compose: context: ..).
# Application sources are taken from analytics/.

FROM php:8.5-cli-alpine3.24

RUN apk add --no-cache \
        icu-libs \
        libzip \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        linux-headers \
        icu-dev \
        libzip-dev \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        pcntl \
        sockets \
        zip \
    && apk del .build-deps \
    && rm -rf \
        /tmp/* \
        /var/tmp/* \
        /usr/local/lib/php/doc \
        /usr/local/share/doc

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY analytics/composer.json analytics/composer.lock ./

# COMPOSER_NO_DEV=1 for production images. Default keeps dev tools (phpunit,
# larastan, pint) so tests and analysis can run inside the same image.
ARG COMPOSER_NO_DEV=0
RUN composer install \
        --no-interaction \
        --no-scripts \
        --prefer-dist \
        --optimize-autoloader \
        $([ "$COMPOSER_NO_DEV" = "1" ] && echo "--no-dev")

COPY analytics/ ./

RUN composer dump-autoload --optimize --no-scripts \
    && mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && touch database/database.sqlite \
    && chown -R www-data:www-data \
        storage \
        bootstrap/cache \
        database \
    && chmod -R ug+rwX \
        storage \
        bootstrap/cache \
        database

USER www-data

EXPOSE 8080

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8080"]
