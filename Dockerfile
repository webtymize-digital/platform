# Webtymize platformu — Coolify için üretim imajı
# PHP-FPM + Nginx (serversideup/php), uygulama 8080 portunda çalışır.
# Açılışta otomatik: migration, storage:link, config/route/view önbellekleri (AUTORUN_*).
ARG PHP_VERSION=8.4
FROM serversideup/php:${PHP_VERSION}-fpm-nginx

ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=true \
    AUTORUN_LARAVEL_STORAGE_LINK=true \
    SSL_MODE=off

WORKDIR /var/www/html

# Profil resimlerini işlemek için GD eklentisi (imaj varsayılan olarak içermez)
USER root
RUN install-php-extensions gd
USER www-data

# Önce bağımlılıklar (kod değişince bu katman yeniden kurulmaz)
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

# Uygulama kodu
COPY --chown=www-data:www-data . .
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi

EXPOSE 8080
