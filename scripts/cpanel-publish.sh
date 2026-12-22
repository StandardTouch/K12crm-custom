
#!/usr/bin/env bash

# cPanel Laravel deployment script
# Application: ~/k12crm-ai
# Public directory: ~/public_html

set -Eeuo pipefail

trap 'status=$?; echo "DEPLOYMENT FAILED at line $LINENO: $BASH_COMMAND (exit: $status)" >&2; exit "$status"' ERR

PHP_BIN="${1:-php}"
APP="$HOME/k12crm-ai"
WEB="$HOME/public_html"

echo "======================================"
echo "Starting cPanel Laravel deployment"
echo "======================================"

echo "Application: $APP"
echo "Web root: $WEB"
echo "PHP binary: $PHP_BIN"

# --------------------------------------------------
# 1. Validate deployment directories
# --------------------------------------------------

if [[ ! -d "$APP" ]]; then
    echo "ERROR: Application directory does not exist."
    exit 1
fi

if [[ ! -f "$APP/artisan" ]]; then
    echo "ERROR: Laravel artisan file is missing."
    exit 1
fi

if [[ ! -f "$APP/vendor/autoload.php" ]]; then
    echo "ERROR: Composer dependencies are missing."
    exit 1
fi

if [[ ! -d "$APP/public" ]]; then
    echo "ERROR: Laravel public directory is missing."
    exit 1
fi

if [[ ! -f "$APP/.env" ]]; then
    echo "ERROR: .env is missing. Create it on the server first."
    exit 1
fi

if [[ "$PHP_BIN" == */* ]]; then
    if [[ ! -x "$PHP_BIN" ]]; then
        echo "ERROR: PHP binary is not executable: $PHP_BIN"
        exit 1
    fi
else
    if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
        echo "ERROR: PHP binary not found: $PHP_BIN"
        exit 1
    fi
fi

mkdir -p "$WEB"

# --------------------------------------------------
# 2. Prepare Laravel directories
# --------------------------------------------------

echo "Preparing Laravel storage directories..."

mkdir -p \
    "$APP/storage/framework/cache/data" \
    "$APP/storage/framework/sessions" \
    "$APP/storage/framework/views" \
    "$APP/storage/logs" \
    "$APP/storage/app/public" \
    "$APP/bootstrap/cache"

chmod -R ug+rwx "$APP/storage" "$APP/bootstrap/cache"

# --------------------------------------------------
# 3. Configure environment
# --------------------------------------------------

echo "Checking Laravel environment..."

if ! grep -q '^APP_PUBLIC_PATH=' "$APP/.env"; then
    printf '\nAPP_PUBLIC_PATH=%s\n' "$WEB" >> "$APP/.env"
fi

# --------------------------------------------------
# 4. Publish public assets
# --------------------------------------------------

echo "Publishing public assets..."

find "$APP/public" \
    -mindepth 1 \
    -maxdepth 1 \
    ! -name storage \
    -exec cp -a {} "$WEB/" \;

# Remove default hosting placeholder if present.
rm -f "$WEB/index.html"

# --------------------------------------------------
# 5. Configure public Laravel entry point
# --------------------------------------------------

echo "Configuring Laravel public entry point..."

cat > "$WEB/index.php" << 'PHP'
<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appRoot = dirname(__DIR__) . '/k12crm-ai';

if (file_exists($maintenance = $appRoot . '/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appRoot . '/vendor/autoload.php';

(require_once $appRoot . '/bootstrap/app.php')
    ->handleRequest(Request::capture());
PHP

# --------------------------------------------------
# 6. Configure storage symlink safely
# --------------------------------------------------

echo "Configuring public storage symlink..."

if [[ -L "$WEB/storage" ]]; then

    # Existing symlink: update its target.
    ln -sfn "$APP/storage/app/public" "$WEB/storage"

elif [[ -e "$WEB/storage" ]]; then

    # Never overwrite an existing real directory containing files.
    if [[ -d "$WEB/storage" ]] &&
       [[ -z "$(find "$WEB/storage" -mindepth 1 -maxdepth 1 -print -quit)" ]]; then

        rmdir "$WEB/storage"

    else
        echo "ERROR: $WEB/storage exists and is not a symlink."
        echo "Inspect this directory before replacing it."
        exit 1
    fi

    ln -s "$APP/storage/app/public" "$WEB/storage"

else

    ln -s "$APP/storage/app/public" "$WEB/storage"

fi

# --------------------------------------------------
# 7. Verify PHP and Laravel
# --------------------------------------------------

cd "$APP"

echo "Checking PHP version..."
"$PHP_BIN" -v

echo "Checking Laravel version..."
"$PHP_BIN" artisan --version

# --------------------------------------------------
# 8. Run database migrations
# --------------------------------------------------

echo "Running database migrations..."

"$PHP_BIN" artisan migrate --force
# Idempotent and sends no email.
"$PHP_BIN" artisan portal:link-guardians

# Creates or updates the StandardTouch super admin, only when SUPER_ADMIN_PASSWORD is set in .env.
"$PHP_BIN" artisan platform:ensure-super-admin

# --------------------------------------------------
# 9. Rebuild Laravel caches
# --------------------------------------------------

echo "Caching Laravel configuration..."

"$PHP_BIN" artisan config:cache

echo "Caching Laravel routes..."

"$PHP_BIN" artisan route:cache

echo "Caching Laravel views..."

"$PHP_BIN" artisan view:cache

# --------------------------------------------------
# 10. Deployment complete
# --------------------------------------------------

echo "======================================"
echo "LARAVEL DEPLOYMENT SUCCESSFUL"
echo "======================================"

echo "Application: $APP"
echo "Public directory: $WEB"
echo "PHP: $PHP_BIN"
