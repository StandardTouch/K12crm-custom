#!/usr/bin/env bash
# Runs on the cPanel server after the app archive has been extracted into ~/k12crm-ai.
set -euo pipefail

PHP_BIN="${1:-php}"
APP="$HOME/k12crm-ai"
WEB="$HOME/public_html"

mkdir -p \
  "$APP/storage/framework/cache/data" \
  "$APP/storage/framework/sessions" \
  "$APP/storage/framework/views" \
  "$APP/storage/logs" \
  "$APP/storage/app/public" \
  "$APP/bootstrap/cache" \
  "$WEB"

chmod -R ug+rwx "$APP/storage" "$APP/bootstrap/cache"

if [ ! -f "$APP/.env" ]; then
  echo ".env is missing in $APP. Create it on the server before deploying." >&2
  exit 1
fi

if ! grep -q '^APP_PUBLIC_PATH=' "$APP/.env"; then
  printf '\nAPP_PUBLIC_PATH=%s\n' "$WEB" >> "$APP/.env"
fi

find "$APP/public" -mindepth 1 -maxdepth 1 ! -name storage -exec cp -a {} "$WEB/" \;
rm -f "$WEB/index.html"

cat > "$WEB/index.php" << 'PHP'
<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appRoot = dirname(__DIR__).'/k12crm-ai';

if (file_exists($maintenance = $appRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appRoot.'/vendor/autoload.php';

(require_once $appRoot.'/bootstrap/app.php')
    ->handleRequest(Request::capture());
PHP

ln -sfn "$APP/storage/app/public" "$WEB/storage"

cd "$APP"
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
