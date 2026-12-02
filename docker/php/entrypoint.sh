#!/bin/sh
set -e

# vendor/ is a named volume, so it starts empty on a fresh machine.
# Install Composer dependencies if the Laravel app exists but vendor/ is missing.
if [ -f composer.json ] && [ ! -f vendor/autoload.php ]; then
  echo "vendor/ is empty - running composer install..."
  composer install --no-interaction --prefer-dist
fi

# php-fpm workers run as www-data, but artisan (docker compose exec) runs as root,
# so files created in these folders end up root-owned and unwritable for php-fpm.
# Re-apply ownership on every container start (restart backend to fix it again).
for dir in storage bootstrap/cache; do
  if [ -d "$dir" ]; then
    chown -R www-data:www-data "$dir"
    chmod -R ug+rwX "$dir"
  fi
done

exec "$@"
