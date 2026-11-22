<?php

namespace App\Support\Import;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceLine;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\ItemCategory;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\Setting;
use App\Models\Company\Store;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use App\Support\Inventory\InvoiceService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * الاستيراد من قاعدة النظام المرجعي (.mdf) إلى سنة فارغة من الحركات:
 * CURRENCY → العملات، PROJECT → المشاريع، StoreCard → المستودعات، CUSTOMER → دليل الحسابات،
 * MATCARD → الأصناف والمواد ووحداتها وأسعارها، Barcode → الباركودات، Configure/ConfigBill → الإعدادات وحسابات الفواتير،
 * أرصدة الحسابات (من Day وRasBegin كما في Rotate) → قيد أرصدة بداية المدة، MatSto → مستند أرصدة بداية لكل مستودع.
 */
final class ReferenceImport
{
    public const TABLES = ['CURRENCY', 'PROJECT', 'StoreCard', 'CUSTOMER', 'MATCARD', 'Barcode', 'MatSto', 'Configure', 'ConfigBill', 'Day'];

    public const PRICE_BASES = ['MPrice' => 'وسطي الشراء', 'LastPrice' => 'آخر شراء', 'RegularPrice' => 'السعر النظامي', 'JardPrice' => 'سعر الجرد'];

    /** MATCARD.Kind → نوع المادة (1 مخزني، 2 خدمي، 5 مادة أولية)؛ Kind = 1 صنف رئيسي. */
    private const ITEM_TYPES = [0 => 1, 5 => 1, 2 => 5, 3 => 5];

    private array $data;

    /** الأعمدة المستعملة من كل جدول: ما ينقص منها في إصدارات النظام المرجعي القديمة يُعامل فارغاً. */
    private const COLUMNS = [
        'CURRENCY' => ['Num', 'Name', 'Name2', 'Part', 'Part2', 'Ramz', 'LastPrice'],
        'PROJECT' => ['Num', 'Kind', 'Name', 'Owner', 'Remark'],
        'StoreCard' => ['Num', 'Name', 'GuardName', 'Remark'],
        'CUSTOMER' => ['Num', 'Name', 'Code', 'Ras', 'Group', 'Currency', 'Kind', 'Owner', 'OwnerM', 'Security', 'RasBegin', 'Address', 'Remark',
            'BillPrice', 'BigRas', 'BigRasAge', 'Mr', 'PayRatio', 'DName1', 'DName2', 'DName3', 'DName4', 'DoomBegin', 'DoomRate', 'DoomAcc',
            'CustDisc', 'IdNum', 'Phone'],
        'MATCARD' => ['Num', 'Name', 'Code', 'EName', 'SName', 'Kind', 'Class', 'Coin', 'Coin2', 'Coin2Conv', 'Mini', 'Maxi', 'RegularPrice',
            'Price1', 'Price2', 'Price3', 'Price4', 'Price5', 'Price21', 'Price22', 'Price23', 'Price24', 'Price25', 'JardPrice', 'Nearest',
            'MaxPrice', 'LastPrice', 'LastPriceDate', 'MPrice', 'Tax', 'DName1', 'DName2', 'DName3', 'DName4',
            'Tree1', 'Tree2', 'Tree3', 'Tree4', 'Tree5', 'Tree6', 'Tree7', 'SelAcc', 'BuyAcc'],
        'Barcode' => ['Num', 'Barcode', 'Coin'],
        'MatSto' => ['MatNum', 'StoNum', 'Quantity'],
        'Configure' => ['CashAccD', 'AllCashAcc', 'MatAcc1', 'Prices1', 'Prices2', 'Prices3', 'Prices4', 'Prices5'],
        'ConfigBill' => ['Num', 'AccNumD', 'SelAcc', 'ReSelAcc', 'BuyAcc', 'ReBuyAcc', 'DiscountAcc1', 'DiscountAcc2', 'CashAccD', 'TaxAccD'],
        'Day' => ['Num', 'Item', 'AccNum', 'Cash', 'CurrencyP', 'Currency', 'Date'],
    ];

    /** مفتاح كل جدول لاستبعاد النسخ القديمة المتروكة في الملف. */
    private const KEYS = [
        'CURRENCY' => ['Num'], 'PROJECT' => ['Num'], 'StoreCard' => ['Num'], 'CUSTOMER' => ['Num'], 'MATCARD' => ['Num'],
        'Barcode' => ['Barcode'], 'MatSto' => ['MatNum', 'StoNum'], 'Configure' => ['Num'], 'ConfigBill' => ['Num'], 'Day' => ['Num', 'Item'],
    ];

    public function __construct(private MdfReader $reader)
    {
        if (! $reader->has('CUSTOMER') && ! $reader->has('MATCARD')) {
            throw new InvalidArgumentException('الملف لا يحوي جداول النظام المرجعي (CUSTOMER وMATCARD).');
        }
        foreach ($reader->read(self::TABLES, self::KEYS) as $table => $rows) {
            $blank = array_fill_keys(self::COLUMNS[$table], null);
            $this->data[$table] = array_map(fn ($r) => $r + $blank, $rows);
        }
    }

    public static function fromFile(string $path): self
    {
        return new self(new MdfReader($path));
    }

    /** ملخص محتوى الملف قبل الاستيراد. */
    public function summary(): array
    {
        $mat = collect($this->data['MATCARD']);
        $cust = collect($this->data['CUSTOMER']);

        return [
            'الحسابات' => $cust->count().' (فرعية '.$cust->where('Kind', 0)->count().')',
            'أصناف المواد' => $mat->where('Kind', 1)->count(),
            'المواد' => $mat->where('Kind', '!=', 1)->count(),
            'الباركودات' => count($this->data['Barcode']),
            'العملات' => collect($this->data['CURRENCY'])->pluck('Name')->implode('، '),
            'المستودعات' => count($this->data['StoreCard']),
            'المشاريع' => count($this->data['PROJECT']),
            'أسطر القيود (للأرصدة)' => count($this->data['Day']),
            'أرصدة المستودعات' => collect($this->data['MatSto'])->where('Quantity', '>', 0)->count(),
        ];
    }

    /**
     * @param  array{chart?:bool, items?:bool, balances?:bool, stock?:bool, retained_account_id?:int|null, price_basis?:string}  $o
     * @return array{counts: array<string,int>, warnings: list<string>, journal_id: ?int, stock_value: float}
     */
    public function run(array $o): array
    {
        $o += ['chart' => true, 'items' => true, 'balances' => true, 'stock' => true, 'retained_account_id' => null, 'price_basis' => 'MPrice'];
        $db = DB::connection(CompanyDatabase::CONNECTION);
        if ($db->table('journals')->exists() || $db->table('invoices')->exists()) {
            throw new InvalidArgumentException('الاستيراد إلى سنة بلا حركات فقط: في هذه السنة قيود أو فواتير. أنشئ سنة أو شركة جديدة واستورد إليها.');
        }
        if (! isset(self::PRICE_BASES[$o['price_basis']])) {
            throw new InvalidArgumentException('اختر سعر بضاعة أول المدة.');
        }

        return $db->transaction(function () use ($o, $db) {
            $counts = [];
            $warnings = [];
            if ($o['chart']) {
                $counts['العملات'] = $this->currencies();
                $counts['المشاريع'] = $this->costCenters();
                $counts['المستودعات'] = $this->stores();
                $counts['الحسابات'] = $this->accounts();
                $this->settings();
            }
            if ($o['items']) {
                [$counts['أصناف المواد'], $counts['المواد'], $counts['الباركودات']] = $this->items();
            }
            $stockValue = 0.0;
            if ($o['stock']) {
                [$counts['مستندات أرصدة بداية'], $stockValue] = $this->stock($o['price_basis']);
            }
            $journalId = null;
            if ($o['balances']) {
                [$journalId, $counts['حسابات لها رصيد بداية']] = $this->balances($o['stock'] ? $stockValue : null, $o['retained_account_id'] ? (int) $o['retained_account_id'] : null);
            }

            // حسابات تستعملها الإعدادات وليست في الدليل المستورد
            $missing = [];
            foreach (InvoiceType::all() as $t) {
                foreach (['default_account_id', 'sales_account_id', 'sales_return_account_id', 'purchase_account_id', 'purchase_return_account_id',
                    'sales_discount_account_id', 'purchase_discount_account_id', 'cash_account_id', 'tax_account_id'] as $col) {
                    if ($t->{$col} && ! Account::whereKey($t->{$col})->where('is_group', false)->exists()) {
                        $missing[] = "تصميم الفواتير \"{$t->name}\": الحساب {$t->{$col}}";
                    }
                }
            }
            foreach (['default_cash_account_id', 'items_account_id', 'funds_account_id', 'pos_difference_account_id'] as $key) {
                $id = Setting::get($key);
                if ($id && ! Account::whereKey($id)->exists()) {
                    $missing[] = "الثوابت العامة ({$key}): الحساب {$id}";
                }
            }
            foreach ($db->table('payment_methods')->whereNotNull('account_id')->get() as $m) {
                if (! Account::whereKey($m->account_id)->exists()) {
                    $missing[] = "وسيلة الدفع \"{$m->name}\": الحساب {$m->account_id}";
                }
            }
            foreach ($db->table('pos_terminals')->whereNotNull('cash_account_id')->get() as $t) {
                if (! Account::whereKey($t->cash_account_id)->exists()) {
                    $missing[] = "نقطة البيع \"{$t->name}\": الصندوق {$t->cash_account_id}";
                }
            }
            if ($missing) {
                $warnings[] = 'حسابات غير موجودة في الدليل المستورد، صحّحها في الإعدادات: '.implode('؛ ', array_unique($missing));
            }

            return ['counts' => $counts, 'warnings' => $warnings, 'journal_id' => $journalId, 'stock_value' => $stockValue];
        });
    }

    private function currencies(): int
    {
        $n = 0;
        foreach ($this->data['CURRENCY'] as $c) {
            $id = (int) $c['Num'];
            if ($id < 1 || trim((string) $c['Name']) === '') {
                continue;
            }
            $existing = Currency::find($id);
            $values = [
                'name' => self::s($c['Name'], 50), 'name_plural' => self::s($c['Name2'], 50), 'part_name' => self::s($c['Part'], 50),
                'part_plural' => self::s($c['Part2'], 50), 'symbol' => self::s($c['Ramz'], 10),
                'rate' => $id === 1 ? 1 : ((float) $c['LastPrice'] ?: ($existing?->rate ?? 1)),
            ];
            $existing ? $existing->update($values) : Currency::create($values + ['id' => $id, 'is_local' => $id === 1, 'decimals' => $id === 1 ? 0 : 2]);
            $n++;
        }

        return $n;
    }

    private function costCenters(): int
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $rows = collect($this->data['PROJECT'])->filter(fn ($p) => (int) $p['Num'] > 0 && (int) $p['Num'] < 65536 && trim((string) $p['Name']) !== '');
        if ($rows->isEmpty()) {
            return 0;
        }
        $db->table('accounts')->update(['cost_center_id' => null]);
        $db->table('user_settings')->update(['default_cost_center_id' => null]);
        $db->table('cost_centers')->delete();
        $ids = $rows->pluck('Num')->map(fn ($v) => (int) $v)->flip();
        foreach ($rows as $p) {
            $db->table('cost_centers')->insert([
                'id' => (int) $p['Num'], 'parent_id' => isset($ids[(int) $p['Owner']]) && (int) $p['Owner'] !== (int) $p['Num'] ? (int) $p['Owner'] : null,
                'is_group' => (int) $p['Kind'] === 1, 'name' => self::s($p['Name'], 100), 'notes' => self::s($p['Remark'], 255),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $rows->count();
    }

    private function stores(): int
    {
        $n = 0;
        foreach ($this->data['StoreCard'] as $s) {
            $id = (int) $s['Num'];
            if ($id < 1 || $id > 65535 || trim((string) $s['Name']) === '') {
                continue;
            }
            Store::updateOrCreate(['id' => $id], ['name' => self::s($s['Name'], 100), 'keeper_name' => self::s($s['GuardName'], 100), 'notes' => self::s($s['Remark'], 255)]);
            $n++;
        }

        return $n;
    }

    private function accounts(): int
    {
        $rows = collect($this->data['CUSTOMER'])->filter(fn ($a) => (int) $a['Num'] > 0 && trim((string) $a['Name']) !== '')->keyBy(fn ($a) => (int) $a['Num']);
        if ($rows->isEmpty()) {
            throw new InvalidArgumentException('لا يوجد دليل حسابات في الملف.');
        }
        DB::connection(CompanyDatabase::CONNECTION)->table('accounts')->delete();
        $currencies = Currency::pluck('id')->flip();
        $local = Currency::local()->id;

        foreach (self::byDepth($rows->all(), 'Owner') as $id => $a) {
            $parent = (int) $a['Owner'];
            Account::create([
                'id' => $id, 'parent_id' => $parent && $parent !== $id && $rows->has($parent) ? $parent : null,
                'is_group' => (int) $a['Kind'] === 1, 'final_account' => min(4, max(0, (int) ($a['OwnerM'] ?? 3))),
                'name' => self::s($a['Name'], 150), 'code' => self::s($a['Code'], 30),
                'currency_id' => isset($currencies[(int) $a['Currency']]) ? (int) $a['Currency'] : $local,
                'security_level' => min(16, max(0, (int) $a['Security'])),
                'default_price_level' => in_array((int) $a['BillPrice'], [1, 2, 3, 4, 5], true) ? (int) $a['BillPrice'] : null,
                'special_discount' => (float) ($a['CustDisc'] ?? 0), 'credit_limit' => (float) $a['BigRas'], 'credit_days' => max(0, (int) $a['BigRasAge']),
                'pay_ratio' => (float) $a['PayRatio'], 'title' => min(2, max(0, (int) $a['Mr'])),
                'address' => self::s($a['Address'], 255), 'phone' => self::s($a['Phone'] ?? null, 30), 'national_id' => self::s($a['IdNum'] ?? null, 30),
                'tag1' => self::s($a['DName1'], 60), 'tag2' => self::s($a['DName2'], 60), 'tag3' => self::s($a['DName3'], 60), 'tag4' => self::s($a['DName4'], 60),
                'depreciation_rate' => (float) ($a['DoomRate'] ?? 0), 'depreciation_opening' => (float) ($a['DoomBegin'] ?? 0),
                'depreciation_account_id' => (int) ($a['DoomAcc'] ?? 0) ?: null, 'salesman_account_id' => (int) ($a['Group'] ?? 0) ?: null,
                'notes' => self::s($a['Remark'], 255),
            ]);
        }

        return $rows->count();
    }

    /** أسماء الأسعار والحسابات الافتراضية (Configure) وحسابات تصاميم الفواتير (ConfigBill). */
    private function settings(): void
    {
        $leaf = fn ($id) => (int) $id > 0 && Account::whereKey((int) $id)->exists() ? (int) $id : null;
        if ($cfg = $this->data['Configure'][0] ?? null) {
            $names = array_map(fn ($i) => trim((string) ($cfg['Prices'.$i] ?? '')), range(1, 5));
            if (array_filter($names)) {
                $current = Setting::get('price_names', []);
                Setting::put('price_names', array_map(fn ($n, $i) => $n !== '' ? $n : ($current[$i] ?? 'السعر '.($i + 1)), $names, array_keys($names)));
            }
            foreach (['default_cash_account_id' => 'CashAccD', 'funds_account_id' => 'AllCashAcc', 'items_account_id' => 'MatAcc1'] as $key => $col) {
                if ($id = $leaf($cfg[$col] ?? 0)) {
                    Setting::put($key, $id);
                }
            }
        }
        $map = ['default_account_id' => 'AccNumD', 'sales_account_id' => 'SelAcc', 'sales_return_account_id' => 'ReSelAcc', 'purchase_account_id' => 'BuyAcc',
            'purchase_return_account_id' => 'ReBuyAcc', 'sales_discount_account_id' => 'DiscountAcc1', 'purchase_discount_account_id' => 'DiscountAcc2',
            'cash_account_id' => 'CashAccD', 'tax_account_id' => 'TaxAccD'];
        $bills = collect($this->data['ConfigBill'])->keyBy(fn ($b) => (int) $b['Num']);
        foreach (InvoiceType::all() as $type) {
            $bill = $bills->get($type->id) ?? $bills->first();
            if (! $bill) {
                break;
            }
            foreach ($map as $col => $ref) {
                if ($id = $leaf($bill[$ref] ?? 0)) {
                    $type->{$col} = $id;
                }
            }
            $type->save();
        }
    }

    /** @return array{0:int, 1:int, 2:int} الأصناف، المواد، الباركودات */
    private function items(): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        foreach (['item_barcodes', 'item_prices', 'item_units', 'item_pricing_rules', 'item_bonuses', 'item_components', 'item_modifiers', 'similar_group_items', 'items', 'item_categories'] as $t) {
            $db->table($t)->delete();
        }
        $all = collect($this->data['MATCARD'])->filter(fn ($m) => (int) $m['Num'] > 0 && trim((string) $m['Name']) !== '')->keyBy(fn ($m) => (int) $m['Num']);
        $cats = $all->filter(fn ($m) => (int) $m['Kind'] === 1);
        foreach (self::byDepth($cats->all(), 'Class') as $id => $c) {
            $parent = (int) $c['Class'];
            ItemCategory::create(['id' => $id, 'parent_id' => $parent !== $id && $cats->has($parent) ? $parent : null,
                'name' => self::s($c['Name'], 100), 'code' => self::s($c['Code'], 30)]);
        }

        $accounts = Account::where('is_group', false)->pluck('id')->flip();
        $items = $all->filter(fn ($m) => (int) $m['Kind'] !== 1);
        $units = [];
        $prices = [];
        foreach ($items as $id => $m) {
            $category = $cats->has((int) $m['Class']) ? (int) $m['Class'] : null;
            for ($t = 7; ! $category && $t >= 1; $t--) {
                $category = $cats->has((int) ($m['Tree'.$t] ?? 0)) ? (int) $m['Tree'.$t] : null;
            }
            Item::create([
                'id' => $id, 'code' => self::s($m['Code'], 30), 'name' => self::s($m['Name'], 150), 'name_en' => self::s($m['EName'], 150),
                'scientific_name' => self::s($m['SName'], 150), 'category_id' => $category,
                'item_type_id' => self::ITEM_TYPES[(int) $m['Kind']] ?? 2, 'tax_rate' => (float) $m['Tax'],
                'min_qty' => (float) $m['Mini'], 'max_qty' => (float) $m['Maxi'], 'rounding' => (float) $m['Nearest'],
                'regular_price' => (float) $m['RegularPrice'], 'inventory_price' => (float) $m['JardPrice'],
                'avg_cost' => (float) $m['MPrice'], 'last_cost' => (float) $m['LastPrice'], 'max_cost' => (float) $m['MaxPrice'],
                'last_cost_date' => $m['LastPriceDate'] ? substr((string) $m['LastPriceDate'], 0, 10) : null,
                'sales_account_id' => isset($accounts[(int) ($m['SelAcc'] ?? 0)]) ? (int) $m['SelAcc'] : null,
                'purchase_account_id' => isset($accounts[(int) ($m['BuyAcc'] ?? 0)]) ? (int) $m['BuyAcc'] : null,
                'tag1' => self::s($m['DName1'], 60), 'tag2' => self::s($m['DName2'], 60), 'tag3' => self::s($m['DName3'], 60), 'tag4' => self::s($m['DName4'], 60),
                'is_active' => true,
            ]);
            $units[] = ['item_id' => $id, 'unit_no' => 1, 'name' => self::s($m['Coin'], 30) ?: 'وحدة', 'factor' => 1];
            $second = (float) $m['Coin2Conv'] > 0 && trim((string) $m['Coin2']) !== '';
            if ($second) {
                $units[] = ['item_id' => $id, 'unit_no' => 2, 'name' => self::s($m['Coin2'], 30), 'factor' => (float) $m['Coin2Conv']];
            }
            foreach (range(1, 5) as $level) {
                if ((float) $m['Price'.$level] > 0) {
                    $prices[] = ['item_id' => $id, 'unit_no' => 1, 'level' => $level, 'price' => round((float) $m['Price'.$level], 4)];
                }
                if ($second && (float) $m['Price2'.$level] > 0) {
                    $prices[] = ['item_id' => $id, 'unit_no' => 2, 'level' => $level, 'price' => round((float) $m['Price2'.$level], 4)];
                }
            }
        }
        $stamp = ['created_at' => now(), 'updated_at' => now()];
        foreach (array_chunk($units, 500) as $chunk) {
            ItemUnit::insert(array_map(fn ($r) => $r + $stamp, $chunk));
        }
        foreach (array_chunk($prices, 500) as $chunk) {
            ItemPrice::insert(array_map(fn ($r) => $r + $stamp, $chunk));
        }

        $barcodes = [];
        $seen = [];
        $twoUnits = collect($units)->where('unit_no', 2)->pluck('item_id')->flip();
        foreach ($this->data['Barcode'] as $b) {
            $code = trim((string) $b['Barcode']);
            $item = (int) $b['Num'];
            if ($code === '' || ! $items->has($item) || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $barcodes[] = ['barcode' => mb_substr($code, 0, 40), 'item_id' => $item, 'unit_no' => (int) $b['Coin'] === 2 && isset($twoUnits[$item]) ? 2 : 1] + $stamp;
        }
        foreach (array_chunk($barcodes, 500) as $chunk) {
            ItemBarcode::insert($chunk);
        }

        return [$cats->count(), $items->count(), count($barcodes)];
    }

    /** مستند أرصدة بداية لكل مستودع من MatSto. @return array{0:int, 1:float} */
    private function stock(string $basis): array
    {
        $type = InvoiceType::whereJsonContains('allowed_kinds', Invoice::OPENING)->orderBy('id')->first();
        if (! $type) {
            throw new InvalidArgumentException('لا يوجد تصميم فاتورة يسمح بنوع "أرصدة بداية".');
        }
        $items = Item::with('type')->get()->keyBy('id');
        $mat = collect($this->data['MATCARD'])->keyBy(fn ($m) => (int) $m['Num']);
        $stores = Store::pluck('id')->flip();
        $byStore = [];
        foreach ($this->data['MatSto'] as $r) {
            $item = $items->get((int) $r['MatNum']);
            $qty = round((float) $r['Quantity'], 4);
            $store = (int) $r['StoNum'] ?: 1;
            if (! $item || $qty <= 0 || ! ($item->type?->tracksStock() ?? false) || ! isset($stores[$store])) {
                continue;
            }
            $m = $mat->get($item->id);
            $price = (float) ($m[$basis] ?? 0) ?: (float) ($m['LastPrice'] ?? 0);
            $byStore[$store][] = ['item_id' => $item->id, 'unit_no' => 1, 'qty' => $qty, 'price' => round(max(0, $price), 4)];
        }
        $ids = [];
        $date = app(CurrentCompany::class)->year->start_date->toDateString();
        foreach ($byStore as $store => $lines) {
            $ids[] = InvoiceService::save(new Invoice, $type, ['kind' => Invoice::OPENING, 'date' => $date, 'store_id' => $store,
                'currency_id' => Currency::local()->id, 'rate' => 1, 'notes' => 'رصيد بداية مستورد من النظام المرجعي'], $lines)->id;
        }

        return [count($ids), round((float) InvoiceLine::whereIn('invoice_id', $ids ?: [0])->whereNull('parent_line_id')->sum('value'), 4)];
    }

    /**
     * قيد أرصدة بداية المدة لحسابات الميزانية: رصيد كل حساب = مجموع أسطره في Day (بالمحلي) + RasBegin، كما يفعل Rotate،
     * أو Ras إن لم تكن في الملف قيود. ويحل محل حساب المواد قيمةُ مستندات أول المدة، ويذهب الفرق إلى حساب الأرباح المدورة.
     *
     * @return array{0:?int, 1:int}
     */
    private function balances(?float $stockValue, ?int $retained): array
    {
        $accounts = Account::where('is_group', false)->get(['id', 'final_account', 'currency_id'])->keyBy('id');
        $currencies = Currency::pluck('rate', 'id');
        $local = Currency::local()->id;
        $itemsAccount = (int) Setting::get('items_account_id', 0);
        $days = collect($this->data['Day']);
        $byAccount = $days->groupBy(fn ($d) => (int) $d['AccNum']);

        $lines = [];
        $sum = 0.0;
        foreach ($this->data['CUSTOMER'] as $a) {
            $id = (int) $a['Num'];
            $acc = $accounts->get($id);
            if (! $acc || ! in_array((int) $acc->final_account, [3, 4], true) || ($stockValue !== null && $id === $itemsAccount)) {
                continue;
            }
            $cur = (int) $acc->currency_id ?: $local;
            $rows = $byAccount->get($id, collect());
            if ($days->isEmpty()) {
                $amount = (float) $a['Ras'];
                $localAmount = $cur === $local ? $amount : $amount * (float) ($currencies[$cur] ?? 1);
            } else {
                $localAmount = $rows->sum(fn ($d) => round((float) $d['Cash'] * ((float) $d['CurrencyP'] ?: 1), 2));
                $amount = $cur === $local ? $localAmount : $rows->filter(fn ($d) => (int) $d['Currency'] === $cur)->sum(fn ($d) => (float) $d['Cash']);
                $begin = (float) $a['RasBegin'];
                $amount += $begin;
                $localAmount += $cur === $local ? $begin : $begin * (float) ($currencies[$cur] ?? 1);
            }
            $amount = round($amount, 4);
            $localAmount = round($localAmount, 4);
            if (abs($localAmount) < 0.005 && abs($amount) < 0.005) {
                continue;
            }
            if ($cur === $local || abs($amount) < 0.0001) {
                $lines[] = ['account_id' => $id, 'amount' => $localAmount, 'notes' => 'رصيد أول المدة'];
                $sum += $localAmount;
            } else {
                $rate = $localAmount / $amount;
                $lines[] = ['account_id' => $id, 'amount' => $amount, 'currency_id' => $cur, 'rate' => $rate, 'notes' => 'رصيد أول المدة'];
                $sum += round($amount * $rate, 4);
            }
        }
        if ($stockValue !== null && abs($stockValue) >= 0.005 && $itemsAccount && $accounts->has($itemsAccount)) {
            $lines[] = ['account_id' => $itemsAccount, 'amount' => $stockValue, 'notes' => 'بضاعة أول المدة'];
            $sum += $stockValue;
        }
        if (abs($sum) >= 0.005) {
            if (! $retained || ! $accounts->has($retained)) {
                throw new InvalidArgumentException('الأرصدة المستوردة غير متوازنة بفرق '.\App\Support\Format::money(abs($sum)).'؛ اختر حساب الأرباح المدورة ليُقيَّد عليه الفرق.');
            }
            $lines[] = ['account_id' => $retained, 'amount' => round(-$sum, 4), 'notes' => 'فرق الأرصدة المستوردة (أرباح وخسائر الدورة السابقة)'];
        }
        if (count($lines) < 2) {
            return [null, 0];
        }
        $journal = Ledger::post(new Journal([
            'kind' => Journal::OPENING, 'date' => app(CurrentCompany::class)->year->start_date->toDateString(),
            'currency_id' => $local, 'rate' => 1, 'notes' => 'أرصدة بداية مستوردة من النظام المرجعي', 'source_type' => 'import',
        ]), $lines);

        return [$journal->id, count($lines)];
    }

    /** يرتب السجلات بحيث يسبق الأصل فروعه. @return array<int, array> */
    private static function byDepth(array $rows, string $parentKey): array
    {
        $depth = [];
        $of = function (int $id, int $guard = 0) use (&$of, &$depth, $rows, $parentKey): int {
            if (isset($depth[$id])) {
                return $depth[$id];
            }
            $parent = (int) ($rows[$id][$parentKey] ?? 0);

            return $depth[$id] = ($parent && $parent !== $id && isset($rows[$parent]) && $guard < 64) ? $of($parent, $guard + 1) + 1 : 0;
        };
        foreach (array_keys($rows) as $id) {
            $of((int) $id);
        }
        uksort($rows, fn ($a, $b) => ($depth[$a] <=> $depth[$b]) ?: ($a <=> $b));

        return $rows;
    }

    private static function s(mixed $v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
