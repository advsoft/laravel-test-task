#!/usr/bin/env sh
set -eu

cd /var/www/html

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

if [ ! -f .env ]; then
    cp .env.example .env
fi

set_env() {
    key="$1"
    value="$2"

    if grep -q "^${key}=" .env; then
        sed -i "s|^${key}=.*|${key}=${value}|" .env
    else
        printf '%s=%s\n' "$key" "$value" >> .env
    fi
}

# Reverb keys must exist before Composer boots artisan with BROADCAST_CONNECTION=reverb.
if ! grep -q '^REVERB_APP_KEY=.\+' .env || ! grep -q '^REVERB_APP_SECRET=.\+' .env || ! grep -q '^REVERB_APP_ID=.\+' .env; then
    set_env REVERB_APP_ID "$(php -r 'echo random_int(100000, 999999);')"
    set_env REVERB_APP_KEY "$(php -r 'echo bin2hex(random_bytes(16));')"
    set_env REVERB_APP_SECRET "$(php -r 'echo bin2hex(random_bytes(16));')"
fi

composer install --no-interaction --prefer-dist

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force --ansi
fi

php artisan migrate --force --no-interaction
php artisan db:seed --force --no-interaction
