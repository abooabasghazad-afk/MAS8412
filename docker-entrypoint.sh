#!/bin/sh
# آماده‌سازی کانتینر MAS: فایل env، کلیدها، مهاجرت دیتابیس و کش کانفیگ.
set -e
cd /var/www/html

if [ ! -f .env ]; then
    cp .env.example .env
fi

# کلید برنامه (برای Crypt کدهای سخنران) و کلید HMAC نشست‌ها؛ فقط وقتی خالی‌اند
# ساخته می‌شوند. در production واقعی هر دو را از بیرون (compose/secret) بدهید.
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi
if ! grep -q '^MAS_SECRET_KEY=.\{32,\}' .env; then
    if [ -n "${MAS_SECRET_KEY:-}" ] && [ "${#MAS_SECRET_KEY}" -ge 32 ]; then
        SECRET="$MAS_SECRET_KEY"
    else
        SECRET=$(php -r 'echo bin2hex(random_bytes(32));')
        echo "[mas-entrypoint] WARNING: MAS_SECRET_KEY was auto-generated inside this container." >&2
        echo "[mas-entrypoint] In multi-container setups, set MAS_SECRET_KEY in the host environment so app and signaling share it!" >&2
    fi
    if grep -q '^MAS_SECRET_KEY=' .env; then
        sed -i "s|^MAS_SECRET_KEY=.*|MAS_SECRET_KEY=${SECRET}|" .env
    else
        echo "MAS_SECRET_KEY=${SECRET}" >> .env
    fi
    export MAS_SECRET_KEY="$SECRET"
fi

# منتظر دیتابیس می‌مانیم و مهاجرت‌ها را اجرا می‌کنیم (idempotent).
php artisan migrate --force

php artisan config:cache

exec "$@"
