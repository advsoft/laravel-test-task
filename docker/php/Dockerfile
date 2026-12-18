FROM php:8.5-fpm

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions pdo_pgsql redis rdkafka bcmath intl pcntl opcache zip \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN groupadd --gid 1000 app \
    && useradd --uid 1000 --gid app --create-home --shell /bin/sh app \
    && mkdir -p /var/www/html \
    && chown -R app:app /var/www/html

COPY docker/php/php.ini /usr/local/etc/php/conf.d/trade-ledger.ini
COPY docker/php/zz-global.conf /usr/local/etc/php-fpm.d/zz-global.conf
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html

USER app

CMD ["php-fpm"]
