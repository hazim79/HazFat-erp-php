#!/bin/bash
# تشغيل حاوية HazFat: انتظار قاعدة البيانات، ثم الترحيلات (في حاوية app فقط)، ثم الأمر المطلوب.
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
  echo "APP_KEY غير معرّف. شغّل سكربت التثبيت أولاً لإنشاء docker/.env" >&2
  exit 1
fi

echo "انتظار قاعدة البيانات..."
for i in $(seq 1 60); do
  if php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); } catch (Throwable $e) { exit(1); }'; then
    break
  fi
  sleep 2
done

php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null

if [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
  php artisan migrate --force
  php artisan hazfat:migrate-companies
fi

chown -R www-data:www-data storage bootstrap/cache

# Apache ينزل بنفسه إلى www-data؛ أي أمر آخر (المجدول مثلاً) يعمل بالمستخدم www-data
if [ "$1" = "apache2-foreground" ]; then
  exec "$@"
fi
exec runuser -u www-data -- "$@"
