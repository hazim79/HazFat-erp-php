#!/bin/bash
# مستخدم النظام: صلاحيات كاملة على قواعد HazFatErp_* فقط (ينشئ قاعدة لكل شركة وسنة)
set -e
mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" <<SQL
CREATE USER IF NOT EXISTS '${HAZFAT_DB_USER}'@'%' IDENTIFIED BY '${HAZFAT_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`HazFatErp\\_%\`.* TO '${HAZFAT_DB_USER}'@'%';
CREATE DATABASE IF NOT EXISTS HazFatErp_main CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
FLUSH PRIVILEGES;
SQL
