<?php

namespace App\Support;

use App\Models\Company\InvoiceType;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** يبني القوائم من config/hazfat_menu.php حسب صلاحيات المستخدم وما نُفِّذ من الشاشات. */
class Menu
{
    /**
     * @return array<string, list<array{permission:?string,label:string,url:?string,shortcut:?string,enabled:bool,phase:int}>>
     */
    public static function for(User $user): array
    {
        $menus = config('hazfat_menu');

        // تصاميم الفواتير: بند لكل تصميم تحت "ادخال حركة المواد" (كما في النظام المرجعي NN1..NN36)
        $designs = InvoiceType::orderBy('menu_order')->get()->map(fn (InvoiceType $t) => [
            $t->name, $t->permissionKey(), 'invoices.screen', $t->shortcut, 4, ['type' => $t->id],
        ])->all();
        $menus['ادخال حركة المواد'] = array_merge($designs, $menus['ادخال حركة المواد']);

        $out = [];
        foreach ($menus as $title => $items) {
            foreach ($items as $entry) {
                [$label, $permission, $route, $shortcut, $phase] = $entry;
                $params = $entry[5] ?? [];
                // null: مدير النظام فقط، و'*': كل المستخدمين
                if ($permission !== '*' && ($permission === null ? ! $user->is_system_admin : ! $user->hasPermission($permission))) {
                    continue;
                }
                $exists = $route !== null && Route::has($route);
                $out[$title][] = [
                    'permission' => $permission,
                    'label' => $label,
                    'url' => $exists ? route($route, $params) : null,
                    'shortcut' => $shortcut,
                    'enabled' => $exists,
                    'phase' => $phase,
                ];
            }
        }

        return $out;
    }

    /**
     * البنود مفهرسة بمفتاح الصلاحية (لأزرار سطح المكتب وشريط الأدوات).
     *
     * @param  array<string, list<array<string, mixed>>>  $menus
     * @return array<string, array<string, mixed>>
     */
    public static function byPermission(array $menus): array
    {
        $index = [];
        foreach ($menus as $items) {
            foreach ($items as $item) {
                if ($item['permission'] && $item['permission'] !== '*') {
                    $index[$item['permission']] = $item;
                }
            }
        }

        return $index;
    }
}
