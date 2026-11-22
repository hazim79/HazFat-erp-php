<?php

namespace App\Support\Demo;

use App\Models\Company\Account;
use App\Models\Company\DiningTable;
use App\Models\Company\Driver;
use App\Models\Company\Hall;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\ItemCategory;
use App\Models\Company\ItemComponent;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\KitchenStation;
use App\Models\Company\LoyaltyCard;
use App\Models\Company\Modifier;
use App\Models\Company\Paper;
use App\Models\Company\PaperLine;
use App\Models\Company\PosTerminal;
use App\Models\Company\Setting;
use App\Models\Company\Store;
use App\Models\CompanyYear;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\Pos\PosService;
use App\Support\Restaurant\RestaurantService;
use App\Support\Inventory\InvoiceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * بيانات تجريبية كاملة لشركة تجارية فيها مطعم: دليل وزبائن وموردون، أصناف ومواد بوحدتين وأسعار وباركودات،
 * أرصدة بداية، ثم حركة كل شهر من بداية السنة حتى اليوم (شراء وبيع ومردودات ومناقلات ومصاريف وإيصالات وشيكات)،
 * ووردية كاشير ومبيعات نقاط بيع، وطلبات مطعم بالطاولات والتوصيل. كل الحركات تمر بالمحركات نفسها.
 * الأرقام ثابتة (بذرة عشوائية ثابتة) فتعطي النتيجة نفسها في كل تثبيت.
 */
final class DemoData
{
    private InvoiceType $type;

    private array $counts = [];

    /** حسابات الزبائن والموردين. */
    private const CUSTOMERS = [1611 => 'سوبرماركت الأمانة', 1612 => 'أسواق دجلة', 1613 => 'بقالة الفرات', 1614 => 'مطعم الريّان'];

    private const SUPPLIERS = [2611 => 'شركة بغداد للمواد الغذائية', 2612 => 'مؤسسة الرافدين للتجارة', 2613 => 'مخابز السلام'];

    /** [رقم، الاسم، الصنف، النوع، الوحدة، الوحدة الكبرى، العامل، كلفة الشراء، سعر الجملة، سعر المفرق، قسم المطبخ] */
    private const ITEMS = [
        [1, 'رز عنبر 1 كغ', 11, 1, 'كيس', 'شوال', 10, 2250, 2750, 3000, null],
        [2, 'سكر 1 كغ', 11, 1, 'كيس', 'شوال', 10, 1100, 1350, 1500, null],
        [3, 'زيت دوار الشمس 1.8 لتر', 11, 1, 'قنينة', 'كرتون', 6, 3600, 4250, 4750, null],
        [4, 'معجون طماطم 400 غم', 12, 1, 'علبة', 'كرتون', 24, 650, 850, 1000, null],
        [5, 'فاصوليا معلبة', 12, 1, 'علبة', 'كرتون', 24, 600, 800, 1000, null],
        [6, 'تونة 160 غم', 12, 1, 'علبة', 'كرتون', 48, 1250, 1600, 1750, null],
        [7, 'شاي أسود 500 غم', 13, 1, 'علبة', 'كرتون', 20, 3400, 4100, 4500, null],
        [8, 'مسحوق غسيل 3 كغ', 20, 1, 'كيس', 'كرتون', 4, 6500, 7750, 8500, null],
        [9, 'سائل جلي 1 لتر', 20, 1, 'قنينة', 'كرتون', 12, 1500, 1900, 2250, null],
        [10, 'مناديل ورقية', 20, 1, 'علبة', 'كرتون', 36, 850, 1100, 1250, null],
        [11, 'ماء معدني 500 مل', 30, 1, 'قنينة', 'صندوق', 24, 150, 210, 250, null],
        [12, 'عصير برتقال 1 لتر', 30, 1, 'علبة', 'كرتون', 12, 1150, 1450, 1750, null],
        [13, 'خدمة توصيل للزبائن', 20, 2, 'مرة', null, 0, 0, 2000, 2000, null],
        [101, 'لحم غنم', 42, 5, 'كغ', null, 0, 24000, 0, 0, null],
        [102, 'دجاج', 42, 5, 'كغ', null, 0, 5500, 0, 0, null],
        [103, 'خبز صمون', 42, 5, 'قطعة', null, 0, 250, 0, 0, null],
        [201, 'وجبة كباب', 41, 4, 'وجبة', null, 0, 0, 9000, 9000, 1],
        [202, 'وجبة تكة دجاج', 41, 4, 'وجبة', null, 0, 0, 7000, 7000, 1],
        [301, 'شاي', 43, 2, 'كوب', null, 0, 0, 750, 750, 2],
        [302, 'لبن', 43, 2, 'كوب', null, 0, 0, 1000, 1000, 2],
        [303, 'أجور توصيل', 43, 2, 'مرة', null, 0, 0, 2000, 2000, null],
    ];

    public function run(CompanyYear $year, int $userId): array
    {
        mt_srand(2026);
        Auth::loginUsingId($userId);
        $this->type = InvoiceType::find(1);
        $start = CarbonImmutable::parse($year->start_date);
        $today = CarbonImmutable::today();
        $end = $year->fiscal_year === $today->year ? $today : CarbonImmutable::parse($year->end_date);

        DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($start) {
            $this->cards();
            $this->opening($start);
        });

        // حركة كل شهر
        for ($month = $start; $month->lessThanOrEqualTo($end); $month = $month->addMonth()) {
            $last = $month->endOfMonth()->lessThan($end) ? $month->endOfMonth() : $end;
            DB::connection(CompanyDatabase::CONNECTION)->transaction(fn () => $this->month($month, $last));
        }
        $this->papers($start, $end);
        if ($year->fiscal_year === $today->year) {
            $this->pointOfSale($userId);
        }

        return $this->counts;
    }

    private function count(string $key, int $n = 1): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $n;
    }

    private function cards(): void
    {
        foreach (self::CUSTOMERS as $id => $name) {
            Account::create(['id' => $id, 'parent_id' => 161, 'name' => $name, 'credit_limit' => 15000000, 'default_price_level' => 1,
                'phone' => '0770'.str_pad((string) ($id * 7), 7, '0', STR_PAD_LEFT), 'address' => 'بغداد']);
        }
        foreach (self::SUPPLIERS as $id => $name) {
            Account::create(['id' => $id, 'parent_id' => 261, 'name' => $name, 'address' => 'بغداد']);
        }
        Account::create(['id' => 163, 'parent_id' => 16, 'name' => 'أوراق وشيكات قبض']);
        Account::create(['id' => 24, 'parent_id' => 2, 'name' => 'جاري الشركاء', 'is_group' => true]);
        Account::create(['id' => 241, 'parent_id' => 24, 'name' => 'جاري الشريك الأول']);
        Account::create(['id' => 242, 'parent_id' => 24, 'name' => 'جاري الشريك الثاني']);
        Setting::put('papers_accounts', [0 => 163, 2 => 163]);
        Setting::put('retained_earnings_account_id', 22);
        Setting::put('profit_distribution', ['distribution_account_id' => 22, 'lines' => [
            ['capital_account_id' => 21, 'current_account_id' => 241, 'percent' => 60],
            ['capital_account_id' => 21, 'current_account_id' => 242, 'percent' => 40],
        ]]);
        Store::firstOrCreate(['id' => 2], ['name' => 'مستودع الفرع', 'keeper_name' => 'أمين مستودع الفرع']);

        foreach ([[1, 'مواد غذائية', null], [11, 'رز وسكر وزيوت', 1], [12, 'معلبات', 1], [13, 'شاي وقهوة', 1], [20, 'منظفات ومستلزمات', null],
            [30, 'مشروبات', null], [40, 'المطعم', null], [41, 'الوجبات', 40], [42, 'المواد الأولية', 40], [43, 'المشروبات الساخنة والباردة', 40]] as [$id, $name, $parent]) {
            ItemCategory::create(['id' => $id, 'name' => $name, 'parent_id' => $parent]);
        }
        foreach (self::ITEMS as [$id, $name, $cat, $type, $unit, $big, $factor, $cost, $wholesale, $retail, $station]) {
            Item::create(['id' => $id, 'code' => sprintf('%04d', $id), 'name' => $name, 'category_id' => $cat, 'item_type_id' => $type,
                'kitchen_station_id' => null, 'min_qty' => $type === 1 ? 10 : 0, 'regular_price' => $retail, 'is_active' => true]);
            ItemUnit::create(['item_id' => $id, 'unit_no' => 1, 'name' => $unit, 'factor' => 1]);
            if ($big) {
                ItemUnit::create(['item_id' => $id, 'unit_no' => 2, 'name' => $big, 'factor' => $factor]);
            }
            foreach ([1 => $wholesale, 3 => $retail, 4 => $retail] as $level => $price) {
                if ($price > 0) {
                    ItemPrice::create(['item_id' => $id, 'unit_no' => 1, 'level' => $level, 'price' => $price]);
                    if ($big) {
                        ItemPrice::create(['item_id' => $id, 'unit_no' => 2, 'level' => $level, 'price' => $price * $factor]);
                    }
                }
            }
            if ($type === 1) {
                ItemBarcode::create(['barcode' => self::ean13('626100'.sprintf('%06d', $id)), 'item_id' => $id, 'unit_no' => 1]);
            }
            $this->count('المواد');
        }
        foreach ([[201, 101, 0.25], [201, 103, 2], [202, 102, 0.35], [202, 103, 2]] as $i => [$meal, $component, $qty]) {
            ItemComponent::create(['item_id' => $meal, 'line_no' => $i + 1, 'component_item_id' => $component, 'unit_no' => 1, 'qty' => $qty]);
        }

        // المطعم
        Hall::create(['id' => 1, 'name' => 'الصالة الرئيسية']);
        Hall::create(['id' => 2, 'name' => 'قسم العائلات', 'sort' => 2]);
        foreach (range(1, 10) as $t) {
            DiningTable::create(['id' => $t, 'hall_id' => $t <= 6 ? 1 : 2, 'name' => (string) $t, 'seats' => $t <= 6 ? 4 : 6]);
        }
        KitchenStation::create(['id' => 1, 'name' => 'المشويات', 'output' => 'both']);
        KitchenStation::create(['id' => 2, 'name' => 'المشروبات', 'output' => 'screen']);
        Item::whereIn('id', [201, 202])->update(['kitchen_station_id' => 1]);
        Item::whereIn('id', [301, 302])->update(['kitchen_station_id' => 2]);
        Modifier::create(['id' => 1, 'name' => 'بدون بصل', 'price' => 0]);
        Modifier::create(['id' => 2, 'name' => 'خبز إضافي', 'price' => 500]);
        DB::connection(CompanyDatabase::CONNECTION)->table('item_modifiers')->insert([
            ['item_id' => 201, 'modifier_id' => 1], ['item_id' => 201, 'modifier_id' => 2], ['item_id' => 202, 'modifier_id' => 2],
        ]);
        Driver::create(['id' => 1, 'name' => 'سائق التوصيل الأول', 'phone' => '07700000001']);
        Setting::put('restaurant', array_merge((array) Setting::get('restaurant', []), ['delivery_fee' => 2000, 'delivery_fee_item_id' => 303]));
        PosTerminal::whereKey(1)->update(['favorites' => [11, 12, 1, 2, 3, 7], 'default_account_id' => null]);
        LoyaltyCard::create(['card_no' => '9000001', 'name' => 'زبون دائم', 'phone' => '07801111111', 'points' => 0, 'is_active' => true]);
        if (! Account::find(339)) {
            Account::create(['id' => 339, 'parent_id' => 33, 'name' => 'فروقات الصندوق', 'final_account' => 2]);
        }
        Setting::put('pos_difference_account_id', 339);
    }

    /** رأس المال وأرصدة بداية المستودع الرئيسي. */
    private function opening(CarbonImmutable $start): void
    {
        $date = $start->toDateString();
        $lines = [];
        foreach (self::ITEMS as [$id, , , $type, , , , $cost]) {
            if (in_array($type, [1, 5], true)) {
                $lines[] = ['item_id' => $id, 'qty' => $type === 5 ? ($id === 103 ? 400 : 20) : mt_rand(150, 300), 'price' => $cost];
            }
        }
        $stock = InvoiceService::save(new Invoice, $this->type, ['kind' => Invoice::OPENING, 'date' => $date, 'store_id' => 1, 'notes' => 'بضاعة أول المدة'], $lines);
        $value = (float) $stock->total;
        Ledger::post(new Journal(['kind' => Journal::OPENING, 'date' => $date, 'notes' => 'أرصدة بداية المدة']), [
            ['account_id' => 181, 'amount' => 25000000], ['account_id' => 182, 'amount' => 40000000],
            ['account_id' => 1313, 'amount' => $value], ['account_id' => 21, 'amount' => -(65000000 + $value)],
        ]);
        $this->count('أرصدة بداية');
    }

    private function month(CarbonImmutable $from, CarbonImmutable $to): void
    {
        $day = fn () => $from->addDays(mt_rand(0, max(0, $from->diffInDays($to))))->toDateString();
        $stockItems = array_values(array_filter(self::ITEMS, fn ($i) => $i[3] === 1));
        // الجملة بالوحدة الكبرى (كرتون/شوال) بسعر الجملة، والمفرق بالقطعة بسعر المفرق
        $pick = function (int $n, bool $retail) use ($stockItems) {
            $lines = [];
            foreach ((array) array_rand($stockItems, $n) as $k) {
                $i = $stockItems[$k];
                $lines[] = $retail || ! $i[5]
                    ? ['item_id' => $i[0], 'qty' => mt_rand(1, 6), 'price' => $i[9]]
                    : ['item_id' => $i[0], 'qty' => mt_rand(1, 4), 'unit_no' => 2, 'price' => $i[8] * $i[6]];
            }

            return $lines;
        };

        // مشتريات آجلة من الموردين
        foreach (range(1, 5) as $n) {
            $lines = [];
            foreach ((array) array_rand($stockItems, 6) as $k) {
                $i = $stockItems[$k];
                $lines[] = ['item_id' => $i[0], 'qty' => mt_rand(6, 12), 'unit_no' => 2, 'price' => round($i[7] * $i[6] * (mt_rand(97, 104) / 100), -1)];
            }
            $this->invoice(1, $day(), $lines, ['account_id' => array_rand(array_slice(self::SUPPLIERS, 0, 2, true)), 'pay_type' => 1]);
        }
        // مواد المطعم الأولية (أول السنة)
        $from->month === 1 && $this->invoice(1, $from->toDateString(), [['item_id' => 101, 'qty' => 5, 'price' => 24000], ['item_id' => 102, 'qty' => 8, 'price' => 5500],
            ['item_id' => 103, 'qty' => 100, 'price' => 250]], ['account_id' => 2613, 'pay_type' => 1]);

        // مبيعات الجملة الآجلة للزبائن والمفرق النقدية
        foreach (range(1, 28) as $n) {
            $this->invoice(0, $day(), $pick(mt_rand(2, 4), false), ['account_id' => array_rand(self::CUSTOMERS), 'pay_type' => 1,
                'discount_type' => 2, 'discount_value' => mt_rand(0, 1) ? 2 : 0]);   // حسم 2% أحياناً
        }
        foreach (range(1, 25) as $n) {
            $this->invoice(0, $day(), $pick(mt_rand(1, 4), true), ['pay_type' => 0]);
        }
        // مردود بيع ومردود شراء ومناقلة للفرع
        $this->invoice(2, $day(), [$pick(1, false)[0]], ['account_id' => 1611, 'pay_type' => 1]);
        if ($from->month % 2 === 0) {
            $i = $stockItems[array_rand($stockItems)];
            $this->invoice(3, $day(), [['item_id' => $i[0], 'qty' => 2, 'price' => $i[7]]], ['account_id' => 2611, 'pay_type' => 1]);
        }
        $transfer = array_map(fn ($l) => ['item_id' => $l['item_id'], 'qty' => mt_rand(5, 12), 'price' => 0], $pick(3, true));
        $this->invoice(7, $day(), $transfer, ['store_id' => 1, 'to_store_id' => 2], InvoiceType::find(3));

        // المصاريف والرواتب وإيصالات القبض والدفع
        $date = $to->toDateString();
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => $date, 'notes' => 'رواتب الشهر']), Ledger::pair(311, 181, 1000000, 'رواتب الشهر'));
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => $date, 'notes' => 'كهرباء ومياه']), Ledger::pair(337, 181, mt_rand(15, 30) * 10000, 'كهرباء ومياه'));
        if (mt_rand(0, 1)) {
            Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => $day(), 'notes' => 'صيانة']), Ledger::pair(331, 181, mt_rand(5, 20) * 10000, 'صيانة'));
        }
        $this->count('قيود ومصاريف', 2);
        foreach (array_keys(self::CUSTOMERS) as $customer) {
            $balance = (float) Account::find($customer)->balance;
            if ($balance > 500000) {
                $amount = round($balance * 0.6, -3);
                Ledger::post(new Journal(['kind' => Journal::RECEIPT, 'date' => $date, 'account_id' => $customer, 'cash_account_id' => 181,
                    'amount' => $amount, 'notes' => 'دفعة من الحساب']), Ledger::pair(181, $customer, $amount, 'دفعة من الحساب'));
                $this->count('إيصالات قبض');
            }
        }
        // إيداع فائض الصندوق في المصرف
        $cash = (float) Account::find(181)->balance;
        if ($cash > 10000000) {
            $amount = round(($cash - 5000000) * 0.8, -5);
            Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => $date, 'notes' => 'إيداع في المصرف']), Ledger::pair(182, 181, $amount, 'إيداع في المصرف'));
        }
        foreach (array_keys(self::SUPPLIERS) as $supplier) {
            $balance = -(float) Account::find($supplier)->balance;
            if ($balance > 500000) {
                $amount = round($balance * 0.7, -3);
                Ledger::post(new Journal(['kind' => Journal::PAYMENT, 'date' => $date, 'account_id' => $supplier, 'cash_account_id' => 182,
                    'amount' => $amount, 'notes' => 'دفعة للمورد بحوالة مصرفية']), Ledger::pair($supplier, 182, $amount, 'دفعة للمورد'));
                $this->count('إيصالات دفع');
            }
        }
    }

    private function invoice(int $kind, string $date, array $lines, array $header = [], ?InvoiceType $type = null): void
    {
        try {
            InvoiceService::save(new Invoice, $type ?? $this->type, $header + ['kind' => $kind, 'date' => $date, 'store_id' => 1,
                'cash_account_id' => 181, 'pay_type' => 0, 'account_id' => null], $lines);
            $this->count(Invoice::kindName($kind));
        } catch (\InvalidArgumentException) {
            // مثل مناقلة أكبر من رصيد المستودع: تُترك
        }
    }

    /** شيكات قبض من زبون: مسدد ومرتجع وقائم. */
    private function papers(CarbonImmutable $start, CarbonImmutable $end): void
    {
        $date = $start->addDays(40)->min($end)->toDateString();
        $paper = Paper::create(['kind' => 2, 'serial_no' => 1, 'date' => $date, 'account_id' => 1612, 'papers_account_id' => 163,
            'currency_id' => 1, 'rate' => 1, 'total' => 1500000, 'notes' => 'شيكات مقابل البضاعة']);
        $amounts = [500000, 500000, 500000];
        foreach ($amounts as $i => $amount) {
            $paper->lines()->create(['line_no' => $i + 1, 'number' => 'CH-'.(5001 + $i), 'bank' => 'مصرف الرافدين', 'amount' => $amount,
                'due_date' => CarbonImmutable::parse($date)->addMonths($i + 1)->toDateString()]);
        }
        $journal = new Journal(['kind' => Journal::PAPERS, 'date' => $date, 'account_id' => 1612, 'amount' => 1500000,
            'notes' => 'شيكات قبض رقم 1', 'source_type' => 'paper']);
        $journal->source_id = $paper->id;
        Ledger::post($journal, Ledger::pair(163, 1612, 1500000, 'شيكات قبض'));
        $paper->update(['journal_id' => $journal->id]);
        $this->count('سندات ديون');

        $lines = $paper->lines()->orderBy('line_no')->get();
        $settleDate = CarbonImmutable::parse($lines[0]->due_date);
        if ($settleDate->lessThanOrEqualTo($end)) {
            $s = new Journal(['kind' => Journal::PAPERS_SETTLE, 'date' => $settleDate->toDateString(), 'account_id' => 1612, 'cash_account_id' => 182,
                'amount' => 500000, 'notes' => 'تسديد شيك CH-5001', 'source_type' => 'paper_line', 'source_id' => $lines[0]->id]);
            Ledger::post($s, Ledger::pair(182, 163, 500000, 'تسديد شيك CH-5001'));
            $lines[0]->update(['status' => PaperLine::SETTLED, 'settled_at' => $settleDate->toDateString(), 'settle_journal_id' => $s->id, 'settle_cash_account_id' => 182]);
        }
    }

    /** وردية كاشير اليوم: مبيعات بدفع نقدي وبطاقة وآجل، وطلبات مطعم مدفوعة، وطاولة مشغولة، وتوصيل خارج مع السائق. */
    private function pointOfSale(int $userId): void
    {
        $terminal = PosTerminal::findOrFail(1);
        $shift = PosService::openShift($terminal, $userId, 250000);
        // [السلة، وسيلة الدفع: 1 نقدي، 2 بطاقة، 0 نصفان]
        $baskets = [[[[11, 6, 250], [12, 2, 1750]], 1], [[[1, 2, 3000], [2, 3, 1500], [7, 1, 4500]], 2],
            [[[3, 1, 4750], [9, 2, 2250]], 1], [[[6, 4, 1750], [4, 3, 1000]], 0]];
        foreach ($baskets as [$cart, $method]) {
            $total = array_sum(array_map(fn ($c) => $c[1] * $c[2], $cart));
            $payments = $method ? [$method => $total] : [1 => $total / 2, 2 => $total / 2];
            PosService::checkout($terminal, $shift, array_map(fn ($c) => ['item_id' => $c[0], 'unit_no' => 1, 'qty' => $c[1], 'price' => $c[2]], $cart), $payments,
                ['loyalty_card_id' => LoyaltyCard::value('id')]);
            $this->count('مبيعات الكاشير');
        }

        // طاولة مدفوعة، وطاولة مشغولة فيها أصناف جاهزة، وطلب توصيل
        $order = RestaurantService::openOrder('dine_in', 3, $userId, ['guests' => 3]);
        RestaurantService::addLine($order, 201, 2, [2], 'نصف استواء');
        RestaurantService::addLine($order, 301, 3);
        RestaurantService::pay($order, $shift, [1 => 2 * 9500 + 3 * 750]);

        $busy = RestaurantService::openOrder('dine_in', 5, $userId, ['guests' => 4]);
        RestaurantService::addLine($busy, 202, 2);
        RestaurantService::addLine($busy, 302, 4);
        RestaurantService::send($busy);
        foreach ($busy->lines()->get() as $line) {
            RestaurantService::advance($line, 'ready');
        }

        $delivery = RestaurantService::openOrder('delivery', null, $userId, ['customer_name' => 'زبون توصيل', 'phone' => '07712345678', 'address' => 'المنصور']);
        RestaurantService::addLine($delivery, 201, 1);
        RestaurantService::send($delivery);
        RestaurantService::setDelivery($delivery, 'out', 1);
        $this->count('طلبات المطعم', 3);
    }

    /** يكمّل رمز EAN-13 برقم التحقق. */
    public static function ean13(string $twelve): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $twelve[$i] * ($i % 2 ? 3 : 1);
        }

        return $twelve.((10 - $sum % 10) % 10);
    }
}
