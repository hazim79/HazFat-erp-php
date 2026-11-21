<?php

namespace App\Models\Company;

use App\Support\Bak\HasBak;

/** نوع المادة: الأنواع الأساسية لا تُحذف، ويضيف المستخدم أنواعاً بسلوك أحدها. */
class ItemType extends CompanyModel
{
    use HasBak;

    public const BEHAVIORS = [
        'stock' => 'مخزني: له رصيد وكلفة',
        'service' => 'خدمي: يُباع ولا رصيد له',
        'kit' => 'مجمّع: بيعه يُخرج مكوناته',
        'meal' => 'وجبة: بيعه يُخرج مكونات وصفته',
        'raw' => 'مادة أولية: تدخل في التصنيع والوصفات',
    ];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public function tracksStock(): bool
    {
        return in_array($this->behavior, ['stock', 'raw'], true);
    }
}
