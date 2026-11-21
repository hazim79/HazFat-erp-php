<?php

use Illuminate\Support\Facades\Schedule;

// النسخ الاحتياطي اليومي التلقائي لكل الشركات والسنوات الفعّالة
Schedule::command('hazfat:backup-all')
    ->dailyAt(config('hazfat.backup_time', '23:30'))
    ->timezone('Asia/Baghdad')
    ->withoutOverlapping();
