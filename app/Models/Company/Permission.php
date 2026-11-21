<?php

namespace App\Models\Company;

/** صلاحية (أعمدة Management في النظام المرجعي). */
class Permission extends CompanyModel
{
    public $incrementing = true;

    public $timestamps = false;

    /** ينسخ قائمة الصلاحيات من config/hazfat_permissions.php ومن تصاميم الفواتير. */
    public static function syncFromConfig(): void
    {
        $sort = 0;
        foreach (config('hazfat_permissions') as $group => $items) {
            foreach ($items as $key => $name) {
                static::updateOrCreate(['key' => $key], ['group' => $group, 'name_ar' => $name, 'sort' => ++$sort]);
            }
        }

        foreach (InvoiceType::orderBy('menu_order')->get() as $type) {
            static::updateOrCreate(
                ['key' => $type->permissionKey()],
                ['group' => 'الفواتير', 'name_ar' => 'فواتير ('.$type->name.')', 'sort' => ++$sort]
            );
        }
    }
}
