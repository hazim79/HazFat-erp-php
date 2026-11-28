<?php

namespace Database\Seeders\Company;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\InvoiceBook;
use App\Models\Company\InvoiceType;
use App\Models\Company\PaymentMethod;
use App\Models\Company\Permission;
use App\Models\Company\PosTerminal;
use App\Models\Company\Setting;
use App\Models\Company\Store;
use App\Models\CompanyYear;

/**
 * قالب الشركة الجديدة (يقابل قاعدة TreeData في النظام المرجعي):
 * دليل الحسابات الافتراضي، العملتان، المستودع، تصاميم الفواتير الأربعة، الإعدادات، الصلاحيات.
 */
class CompanyTemplateSeeder
{
    public function run(CompanyYear $year): void
    {
        $this->currencies();
        $this->accounts();
        Store::create(['id' => 1, 'name' => 'المستودع الرئيسي', 'keeper_name' => 'أمين المستودع']);
        InvoiceBook::create(['id' => 1, 'name' => 'الدفتر العام']);
        $this->invoiceTypes();
        $this->settings($year);
        $this->pointOfSale();
        Permission::syncFromConfig();
    }

    private function currencies(): void
    {
        Currency::create([
            'id' => 1, 'name' => 'دينار عراقي', 'name_plural' => 'دنانير عراقية', 'part_name' => 'فلس',
            'part_plural' => 'فلوس', 'symbol' => 'د.ع', 'rate' => 1, 'decimals' => 0, 'is_local' => true,
        ]);
        Currency::create([
            'id' => 2, 'name' => 'دولار', 'name_plural' => 'دولارات', 'part_name' => 'سنت',
            'part_plural' => 'سنتات', 'symbol' => '$', 'rate' => 1310, 'decimals' => 2, 'is_local' => false,
        ]);
    }

    private function accounts(): void
    {
        $rows = json_decode(file_get_contents(database_path('data/template/accounts.json')), true);
        // الآباء قبل الأبناء ليُبنى tree_code من الأصل
        usort($rows, fn ($a, $b) => strlen((string) $a['id']) <=> strlen((string) $b['id']) ?: $a['id'] <=> $b['id']);

        foreach ($rows as $row) {
            Account::create([
                'id' => $row['id'],
                'parent_id' => $row['parent_id'],
                'name' => $row['name'],
                'is_group' => $row['is_group'],
                'final_account' => $row['final_account'],
            ]);
        }
    }

    private function invoiceTypes(): void
    {
        $common = [
            'purchase_account_id' => 341, 'purchase_return_account_id' => 342,
            'sales_account_id' => 4511, 'sales_return_account_id' => 4512,
            'sales_discount_account_id' => 4513, 'purchase_discount_account_id' => 343,
            'cash_account_id' => 181, 'default_store_id' => 1, 'default_currency_id' => 1, 'default_book_id' => 1,
            'min_profit_percent' => 2, 'max_profit_percent' => 50,
            'options' => ['instant_stock', 'instant_balances'],
        ];

        $designs = [
            [1, 'فواتير البيع والشراء', [0, 1, 2, 3, 4], 0, 'Ctrl+F2'],
            [2, 'طلبيات البيع والشراء', [9, 10], 9, 'Ctrl+F3'],
            [3, 'المناقلات بين المستودعات', [7], 7, 'Ctrl+F4'],
            [4, 'التصنيع', [8], 8, 'Ctrl+F5'],
        ];

        foreach ($designs as [$id, $name, $kinds, $default, $shortcut]) {
            InvoiceType::create($common + [
                'id' => $id, 'name' => $name, 'menu_order' => $id, 'shortcut' => $shortcut,
                'allowed_kinds' => $kinds, 'default_kind' => $default,
            ]);
        }
    }

    /** نقطة البيع الأولى (الصندوق 181) ووسيلة البطاقة على المصرف 182. */
    private function pointOfSale(): void
    {
        PaymentMethod::whereKey(2)->whereNull('account_id')->update(['account_id' => 182]);
        PosTerminal::firstOrCreate(['id' => 1], ['name' => 'الكاشير 1', 'cash_account_id' => 181, 'favorites' => []]);
    }

    private function settings(CompanyYear $year): void
    {
        $values = [
            'price_names' => ['سعر الجملة', 'سعر نصف الجملة', 'سعر المفرق', 'سعر المستهلك', 'السعر الخاص'],
            'item_tag_names' => ['الشرح 1', 'الشرح 2', 'الشرح 3', 'الشرح 4'],
            'account_tag_names' => ['الشرح 1', 'الشرح 2', 'الشرح 3', 'الشرح 4'],
            'default_cash_account_id' => 181,      // حساب الصندوق
            'funds_account_id' => 18,              // حساب الأموال
            'items_account_id' => 1313,            // حساب المواد (المواد الجاهزة للبيع)
            'papers_account_id' => null,           // ح أوراق القبض والدفع
            'period_start' => $year->start_date->toDateString(),
            'period_end' => $year->end_date->toDateString(),
            'min_profit_percent' => 2,
            'max_profit_percent' => 50,
            'date_type' => 'gregorian',            // gregorian / hijri
            'show_cost_center' => true,
            'show_currency' => true,
            'message_after_save' => false,
            'tax_mode' => 'none',
            'tax_rate' => 0,
            'report_header' => [],
            'payment_cards' => [],
            'desktop_shortcuts' => [
                'card.item', 'card.account', 'invoice.design.1', 'entry.cash_day', 'entry.complex',
                'report.account_statement', 'report.balances', 'report.store_daily', 'report.item_movement',
                'report.statistics', 'report.stock', 'report.items_tree',
            ],
        ];

        foreach ($values as $key => $value) {
            Setting::create(['key' => $key, 'value' => $value]);
        }
    }
}
