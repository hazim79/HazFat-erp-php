<?php

return [
    // وقت النسخ الاحتياطي اليومي التلقائي (HH:MM)، وعدد النسخ المحفوظة لكل سنة
    'backup_time' => env('BACKUP_TIME', '23:30'),
    'backup_keep' => (int) env('BACKUP_KEEP', 30),
];
