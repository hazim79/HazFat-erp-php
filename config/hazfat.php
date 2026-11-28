<?php

return [
    // وقت النسخ الاحتياطي اليومي التلقائي (HH:MM)، وعدد النسخ المحفوظة لكل سنة
    'backup_time' => env('BACKUP_TIME', '23:30'),
    'backup_keep' => (int) env('BACKUP_KEEP', 30),
    // مجلد أدوات قاعدة البيانات (mysqldump و mysql). فارغ = من مسار النظام PATH (Docker وLinux)،
    // وفي مثبّت الويندوز مجلد bin الخاص بقاعدة البيانات المرفقة
    'mysql_bin' => env('MYSQL_BIN_DIR', ''),
];
