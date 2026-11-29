#!/bin/sh
set -eu
cd /app
umask 0027

service="${1:-web}"
if [ "$#" -gt 0 ]; then shift; fi
case "$service" in
  web|init|queue|schedule|artisan) ;;
  *) echo "Unknown service: $service (expected web, init, queue, schedule, artisan)" >&2; exit 1 ;;
esac

# APP_KEY is injected, never generated on a container restart.
if [ -z "${APP_KEY:-}" ]; then
  echo 'APP_KEY is required; generate it once and store it in the runtime environment.' >&2
  exit 1
fi
mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
  storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
if [ ! -w storage/framework/views ] || [ ! -w bootstrap/cache ]; then
  echo 'storage and bootstrap/cache must be writable by www-data (uid 33).' >&2
  exit 1
fi

php artisan package:discover --no-interaction
php artisan config:cache --no-interaction

case "$service" in
  init)
    php artisan app:check-services --no-interaction
    exec php artisan migrate --force --no-interaction "$@"
    ;;
  web)
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
    exec frankenphp run --config /app/docker/Caddyfile --adapter caddyfile "$@"
    ;;
  queue) exec php artisan queue:work --sleep=3 --tries=3 --timeout=90 --no-interaction "$@" ;;
  schedule) exec php artisan schedule:work --no-interaction "$@" ;;
  artisan) exec php artisan "$@" ;;
esac
