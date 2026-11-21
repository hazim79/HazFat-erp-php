# صورة HazFat ERP: PHP 8.3 + Apache. تُبنى من مجلد docker:
#   docker compose build
ARG BASE_IMAGE=php:8.3-apache-bookworm

# ---- مرحلة البناء: تنزيل حزم PHP (تحتاج git و composer، ولا تدخل الصورة النهائية) ----
FROM ${BASE_IMAGE} AS build
RUN sed -i 's|http://deb.debian.org|https://deb.debian.org|g' /etc/apt/sources.list.d/debian.sources \
 && apt-get update \
 && apt-get install -y --no-install-recommends git unzip \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
# إن وُجد مجلد vendor يُكتفى بحذف حزم التطوير منه، وإلا تُنزَّل الحزم
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist \
 && find vendor -name .git -type d -prune -exec rm -rf {} + \
 && rm -rf docker/.env docker/backups

# ---- الصورة النهائية ----
FROM ${BASE_IMAGE}
RUN sed -i 's|http://deb.debian.org|https://deb.debian.org|g' /etc/apt/sources.list.d/debian.sources \
 && apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev libzip-dev mariadb-client \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl zip opcache \
 && apt-get purge -y --auto-remove libicu-dev libzip-dev \
 && apt-get install -y --no-install-recommends libicu72 libzip4 \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers

COPY docker/php/hazfat.ini /usr/local/etc/php/conf.d/hazfat.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY --from=build /app /var/www/html
RUN php artisan package:discover --ansi \
 && mkdir -p storage/app/backups storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod +x docker/entrypoint.sh

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["apache2-foreground"]
