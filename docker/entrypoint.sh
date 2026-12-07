#!/bin/sh
# Migrate, seed and create the first administrator (idempotent), then serve.
set -e
cd /var/www/lo-cms

if [ -z "$SECURITY_SALT" ]; then
    echo "SECURITY_SALT must be set (a long random string)." >&2
    exit 1
fi

chown -R www-data:www-data /data tmp logs
# su keeps the environment (busybox su without -l), so setup sees DATABASE_URL etc.
su www-data -s /bin/sh -c 'bin/cake cache clear_all >/dev/null 2>&1 || true'
su www-data -s /bin/sh -c "bin/cake setup${ADMIN_USERNAME:+ --admin-username $ADMIN_USERNAME}${ADMIN_EMAIL:+ --admin-email $ADMIN_EMAIL}"

php-fpm -D
exec nginx -g 'daemon off;'
