# ==============================================================================
# Stage 1: PHP 8.3 + Apache Base (Read-Only Root FS & Dynamic $PORT Compatible)
# ==============================================================================
FROM php:8.3-apache AS php-base

RUN apt-get update && apt-get install -y --no-install-recommends \
        curl \
        unzip \
        libpng-dev \
        libjpeg62-turbo-dev \
        libwebp-dev \
        libfreetype6-dev \
        libicu-dev \
        libzip-dev \
        libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        mbstring \
        bcmath \
        exif \
        gd \
        intl \
        zip \
        opcache \
    && rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.* \
    && a2enmod mpm_prefork rewrite headers \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Configure PHP & Apache at build time so runtime never writes outside /tmp (Vercel Containers)
RUN { \
        echo "upload_max_filesize=8M"; \
        echo "post_max_size=10M"; \
        echo "memory_limit=256M"; \
        echo "max_execution_time=60"; \
        echo "opcache.enable=1"; \
        echo "opcache.validate_timestamps=0"; \
    } > /usr/local/etc/php/conf.d/774hub.ini \
    && echo 'Listen 0.0.0.0:${PORT}' > /etc/apache2/ports.conf \
    && { \
        echo '<VirtualHost *:${PORT}>'; \
        echo '    ServerName localhost'; \
        echo '    DocumentRoot /var/www/html/public'; \
        echo '    <Directory /var/www/html/public>'; \
        echo '        Options -Indexes +FollowSymLinks'; \
        echo '        AllowOverride All'; \
        echo '        Require all granted'; \
        echo '    </Directory>'; \
        echo '    ErrorLog /dev/stderr'; \
        echo '    CustomLog /dev/stdout combined'; \
        echo '</VirtualHost>'; \
    } > /etc/apache2/sites-available/000-default.conf \
    && { \
        echo 'ServerName localhost'; \
        echo 'DefaultRuntimeDir /tmp/apache2-run'; \
        echo 'PidFile /tmp/apache2-run/apache2.pid'; \
    } > /etc/apache2/conf-enabled/774hub-runtime.conf \
    && sed -ri 's|^export APACHE_RUN_DIR=.*|export APACHE_RUN_DIR=/tmp/apache2-run|' /etc/apache2/envvars \
    && sed -ri 's|^export APACHE_PID_FILE=.*|export APACHE_PID_FILE=/tmp/apache2-run/apache2.pid|' /etc/apache2/envvars \
    && sed -ri 's|^export APACHE_LOCK_DIR=.*|export APACHE_LOCK_DIR=/tmp/apache2-lock|' /etc/apache2/envvars \
    && sed -ri 's|^export APACHE_LOG_DIR=.*|export APACHE_LOG_DIR=/tmp/apache2-log|' /etc/apache2/envvars

WORKDIR /var/www/html

# ==============================================================================
# Stage 2: Composer Dependencies
# ==============================================================================
FROM php-base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader

# ==============================================================================
# Stage 3: Frontend Assets (Node 22 + Vite 7 + Tailwind CSS v4)
# ==============================================================================
FROM node:22-alpine AS frontend

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm install --no-audit --no-fund

COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
COPY --from=vendor /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views

RUN npm run build

# ==============================================================================
# Stage 4: Final Production Runtime Image (Vercel Containers & Railway Ready)
# ==============================================================================
FROM php-base AS runtime

ENV APP_NAME="774 HUB" \
    APP_ENV=staging \
    APP_DEBUG=false \
    APP_TIMEZONE=Asia/Jakarta \
    APP_DEMO_MODE=true \
    LOG_CHANNEL=stderr \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    QUEUE_CONNECTION=sync \
    APP_STORAGE_PATH=/tmp/774hub/storage \
    APP_CONFIG_CACHE=/tmp/774hub/cache/config.php \
    APP_EVENTS_CACHE=/tmp/774hub/cache/events.php \
    APP_ROUTES_CACHE=/tmp/774hub/cache/routes.php \
    VIEW_COMPILED_PATH=/tmp/774hub/storage/framework/views

WORKDIR /var/www/html

COPY . /var/www/html
COPY --from=vendor /var/www/html/vendor /var/www/html/vendor
COPY --from=frontend /app/public/build /var/www/html/public/build

COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh \
    && mkdir -p \
        storage/app/public \
        storage/app/private/invoices \
        storage/fonts \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && php artisan package:discover --ansi \
    && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
       APP_STORAGE_PATH=/var/www/html/storage \
       VIEW_COMPILED_PATH=/var/www/html/storage/framework/views \
       php artisan view:cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/public/images/products

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
