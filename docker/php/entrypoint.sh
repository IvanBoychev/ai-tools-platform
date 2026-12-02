#!/bin/sh
set -e

# vendor/ is a named volume, so it starts empty on a fresh machine.
# Install Composer dependencies if the Laravel app exists but vendor/ is missing.
if [ -f composer.json ] && [ ! -f vendor/autoload.php ]; then
  echo "vendor/ is empty - running composer install..."
  composer install --no-interaction --prefer-dist
fi

exec "$@"
