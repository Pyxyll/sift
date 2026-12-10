#!/bin/sh
# Entry point for the production image. ROLE picks what this container runs.
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache

case "${ROLE:-web}" in
  web)
    php artisan migrate --force
    php artisan sift:reset-demo --if-empty
    php artisan sift:calls:import
    exec frankenphp php-server --root public/ --listen :8080
    ;;
  worker)
    exec php artisan queue:work --tries=1 --timeout=180 --sleep=1
    ;;
  scheduler)
    exec php artisan schedule:work
    ;;
  *)
    echo "Unknown ROLE: ${ROLE}" >&2
    exit 1
    ;;
esac
