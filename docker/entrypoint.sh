#!/bin/sh
set -e

cd /var/www/html

# 1. Default dynamic HTTP port (Vercel defaults to 80 or injects $PORT; Railway injects $PORT)
export PORT="${PORT:-80}"

# 2. Prepare writable runtime directories in /tmp (works on Vercel read-only FS & Railway)
export APP_STORAGE_PATH="${APP_STORAGE_PATH:-/tmp/774hub/storage}"
export APP_CONFIG_CACHE="${APP_CONFIG_CACHE:-/tmp/774hub/cache/config.php}"
export APP_EVENTS_CACHE="${APP_EVENTS_CACHE:-/tmp/774hub/cache/events.php}"
export APP_ROUTES_CACHE="${APP_ROUTES_CACHE:-/tmp/774hub/cache/routes.php}"
export VIEW_COMPILED_PATH="${VIEW_COMPILED_PATH:-/tmp/774hub/storage/framework/views}"

mkdir -p \
    /tmp/apache2-run \
    /tmp/apache2-lock \
    /tmp/apache2-log \
    /tmp/774hub/cache \
    "${APP_STORAGE_PATH}/app/public" \
    "${APP_STORAGE_PATH}/app/private/invoices" \
    "${APP_STORAGE_PATH}/fonts" \
    "${APP_STORAGE_PATH}/framework/cache/data" \
    "${APP_STORAGE_PATH}/framework/sessions" \
    "${VIEW_COMPILED_PATH}" \
    "${APP_STORAGE_PATH}/logs"

if [ -d /var/www/html/storage/framework/views ]; then
    cp -a /var/www/html/storage/framework/views/. "${VIEW_COMPILED_PATH}/" 2>/dev/null || true
fi

# 3. Map Railway MySQL variables (supports DB_*, MYSQL_PUBLIC_URL, DB_URL, and MYSQL*)
export DB_CONNECTION="${DB_CONNECTION:-mysql}"
if [ -z "${DB_URL:-}" ] && [ -n "${MYSQL_PUBLIC_URL:-}" ]; then
    export DB_URL="${MYSQL_PUBLIC_URL}"
fi
export DB_HOST="${DB_HOST:-${MYSQLHOST:-127.0.0.1}}"
export DB_PORT="${DB_PORT:-${MYSQLPORT:-3306}}"
export DB_DATABASE="${DB_DATABASE:-${MYSQLDATABASE:-${MYSQL_DATABASE:-railway}}}"
export DB_USERNAME="${DB_USERNAME:-${MYSQLUSER:-root}}"
export DB_PASSWORD="${DB_PASSWORD:-${MYSQLPASSWORD:-${MYSQL_ROOT_PASSWORD:-}}}"

# 4. Ensure APP_KEY exists so container never crashes with 500 MissingAppKeyException
if [ -z "${APP_KEY:-}" ]; then
    export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    echo "[774 HUB] WARNING: APP_KEY belum diset di Environment Variables. Menggunakan APP_KEY sementara."
fi

# 5. Fast check for database state (skips artisan migrate on cold-starts once DB is initialized)
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    DB_STATE="$(php -r '
        try {
            $url = getenv("DB_URL");
            if ($url) {
                $parts = parse_url($url);
                $host = $parts["host"] ?? "127.0.0.1";
                $port = $parts["port"] ?? 3306;
                $db   = ltrim($parts["path"] ?? "/railway", "/");
                $user = isset($parts["user"]) ? rawurldecode($parts["user"]) : "root";
                $pass = isset($parts["pass"]) ? rawurldecode($parts["pass"]) : "";
            } else {
                $host = getenv("DB_HOST") ?: "127.0.0.1";
                $port = getenv("DB_PORT") ?: 3306;
                $db   = getenv("DB_DATABASE") ?: "railway";
                $user = getenv("DB_USERNAME") ?: "root";
                $pass = getenv("DB_PASSWORD") ?: "";
            }
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass, [
                PDO::ATTR_TIMEOUT => 4,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $migCount = (int) $pdo->query("SELECT COUNT(*) FROM migrations")->fetchColumn();
            $usrCount = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $prdCount = (int) $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
            echo "READY:{$migCount}:{$usrCount}:{$prdCount}";
        } catch (Throwable $e) {
            echo "NEED_MIGRATE";
        }
    ' 2>/dev/null || echo "NEED_MIGRATE")"

    MIG_COUNT="$(echo "$DB_STATE" | cut -d: -f2)"
    USR_COUNT="$(echo "$DB_STATE" | cut -d: -f3)"
    PRD_COUNT="$(echo "$DB_STATE" | cut -d: -f4)"

    if [ "$DB_STATE" = "NEED_MIGRATE" ] || [ "${MIG_COUNT:-0}" -lt 6 ]; then
        echo "[774 HUB] Menjalankan migrasi database..."
        php artisan migrate --force || echo "[774 HUB] WARNING: Migrasi database gagal — cek konfigurasi DB_HOST/DB_PORT/MYSQL_PUBLIC_URL."
        USR_COUNT="$(php -r "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo \App\Models\User::count();" 2>/dev/null || echo "skip")"
        PRD_COUNT="$(php -r "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo \App\Models\Product::count();" 2>/dev/null || echo "skip")"
    fi

    if [ "${RUN_SEEDER:-auto}" = "true" ] || [ "$USR_COUNT" = "0" ]; then
        echo "[774 HUB] Mengisi seeder awal & katalog menu ke database..."
        WHATSAPP_DRIVER=mock MAIL_MAILER=log php artisan db:seed --force || true
    elif [ "$PRD_COUNT" = "0" ]; then
        echo "[774 HUB] Mengisi katalog menu 774 HUB..."
        php artisan db:seed --class="Database\\Seeders\\RolePermissionSeeder" --force || true
        php artisan db:seed --class="Database\\Seeders\\BaseConfigSeeder" --force || true
        php artisan db:seed --class="Database\\Seeders\\MenuCatalogSeeder" --force || true
    fi
fi

# 6. Cache runtime config into /tmp and set ownership for Apache www-data
php artisan config:cache >/dev/null 2>&1 || true
chown -R www-data:www-data /tmp/774hub /tmp/apache2-run /tmp/apache2-lock /tmp/apache2-log 2>/dev/null || true
chmod -R ug+rwX /tmp/774hub 2>/dev/null || true

echo "[774 HUB] Container siap melayani di 0.0.0.0:${PORT}"
exec apache2-foreground
