<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * مصطلحات البرنامج (LabelName في المرجع): الاسم الافتراضي من config/hazfat_labels.php،
 * والتسمية الجديدة التي يختارها المستخدم من جدول label_overrides في القاعدة المركزية.
 */
final class Labels
{
    /** @var array<string, string>|null */
    private static ?array $overrides = null;

    public static function get(string $key): string
    {
        self::$overrides ??= DB::table('label_overrides')->whereNotNull('custom_ar')->pluck('custom_ar', 'key')->all();

        return self::$overrides[$key] ?? config('hazfat_labels.'.$key) ?? $key;
    }

    public static function flush(): void
    {
        self::$overrides = null;
    }
}
