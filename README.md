# HazFat ERP — نظام محاسبة ومستودعات ونقاط بيع ومطاعم

النظام الجديد HazFat: نظام عربي للمحاسبة والمستودعات والمبيعات والمشتريات، ومعه نقاط البيع والمطاعم.

- التقنيات: PHP 8.3 + Laravel 13 + Livewire 4 + MySQL 8، وواجهة RTL تعمل من المتصفح على شبكة محلية.
- البلد: العراق (دينار عراقي + دولار، النظام المحاسبي الموحد).
- قاعدة مركزية `HazFatErp_main` + قاعدة لكل شركة ولكل سنة مالية `HazFatErp_{رقم الشركة}_{السنة}`.

## الوثائق
- `docs/analysis/`: تحليل النظام المرجعي وبحث نقاط البيع والمطاعم، وخطة العمل (`09_work_plan.md`).
- `docs/01-database-design.md`: تصميم قاعدة البيانات (المرحلة 0).
- `docs/02-requirements.md`: متطلبات الشاشات (المرحلة 0).
- `docs/prototypes/`: النماذج الأولية للشاشات الرئيسية (المرحلة 0).
- `docs/03-docker-install.md`: التثبيت على Docker والنسخ الاحتياطي والنقل إلى خادم جديد.

## التثبيت على Docker (للاستخدام الفعلي)
خادم واحد (Windows 10/11 أو Linux) وبقية الأجهزة تفتح النظام من المتصفح. التفاصيل في [`docs/03-docker-install.md`](docs/03-docker-install.md):

```powershell
cd docker
powershell -ExecutionPolicy Bypass -File .\install-windows.ps1
```

## التشغيل للتطوير
المتطلبات: PHP 8.3 (مع pdo_mysql و zip و intl و mbstring)، Composer، MySQL 8 (ومعه أداتا `mysql` و `mysqldump`).

```bash
composer install
cp .env.example .env
php artisan key:generate
```

عدّل في `.env` بيانات الدخول إلى MySQL (`DB_USERNAME` و`DB_PASSWORD`). يحتاج المستخدم صلاحية إنشاء قواعد البيانات، لأن كل شركة وسنة تُنشأ لها قاعدة مستقلة. ثم:

```bash
mysql -u root -e "CREATE DATABASE HazFatErp_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan migrate
php artisan serve
```

افتح `http://127.0.0.1:8000`. في التشغيل الأول تظهر شاشة إنشاء مدير النظام والشركة الأولى.

## الاختبارات
تعمل على قاعدة `HazFatErp_test` وشركة اختبار رقم 99 (`HazFatErp_99_2099`) تُحذف بعد كل اختبار:

```bash
mysql -u root -e "CREATE DATABASE HazFatErp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan test
```
