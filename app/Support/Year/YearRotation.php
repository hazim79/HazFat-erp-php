<?php

namespace App\Support\Year;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceLine;
use App\Models\Company\InvoiceType;
use App\Models\Company\Journal;
use App\Models\Company\Setting;
use App\Models\CompanyYear;
use App\Reports\Inventory;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use App\Support\Inventory\InvoiceService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * تدوير الميزانية (يحاكي Rotate/RotateMat في النظام المرجعي):
 * 1. تُنشأ قاعدة السنة التالية HazFatErp_NN_YYYY+1، وتُنقل إليها البطاقات والإعدادات كما هي.
 * 2. تُولَّد مستندات "أرصدة بداية" (نوع 4) لكل مستودع بكميات آخر المدة وبالسعر المختار.
 * 3. يُولَّد قيد أرصدة بداية المدة (نوع 10) لحسابات الميزانية فقط، ويحل محل رصيد حساب المواد قيمةُ بضاعة آخر المدة،
 *    ويذهب الفرق (ربح السنة أو خسارتها) إلى حساب الأرباح المدورة.
 * 4. تُنقل أوراق القبض والدفع غير المسددة اختيارياً، ويمكن استبعاد الحسابات والمواد ذات الرصيد الفارغ.
 *
 * تبقى قاعدة السنة السابقة كما هي. وإن كانت السنة التالية موجودة (تدوير سابق) فلا تُنسخ البطاقات ثانية،
 * بل يُعاد توليد قيد الأرصدة ومستندات أول المدة فقط (بعد تعديلات متأخرة على السنة السابقة).
 */
final class YearRotation
{
    public const PRICE_BASES = [
        'avg' => 'وسطي الشراء', 'last' => 'آخر شراء', 'none' => 'بلا سعر',
        'regular' => 'السعر النظامي', 'inventory' => 'سعر الجرد',
    ];

    /** جداول الحركات: لا تُنسخ إلى السنة الجديدة. */
    private const MOVEMENT_TABLES = [
        'migrations', 'journals', 'journal_lines', 'invoices', 'invoice_lines', 'invoice_payments', 'held_invoices',
        'papers', 'paper_lines', 'pos_shifts', 'loyalty_transactions', 'restaurant_orders', 'restaurant_order_lines',
        'salesman_visits', 'shipments', 'item_stock', 'transfer_log', 'transfer_links', 'transfer_exports',
    ];

    /** جداول تابعة للمادة: تُستبعد أسطرها مع المادة المستبعدة. */
    private const ITEM_OWNED = ['item_units', 'item_prices', 'item_barcodes', 'item_pricing_rules', 'item_bonuses', 'item_modifiers', 'similar_group_items'];

    public function __construct(private CompanyDatabase $databases) {}

    /** القيم الافتراضية لشاشة التدوير من إعدادات السنة المفتوحة. */
    public static function defaults(CompanyYear $year): array
    {
        $retained = Setting::get('retained_earnings_account_id');

        return [
            'end_date' => $year->end_date->toDateString(),
            'price_basis' => 'avg',
            'items_account_id' => Setting::get('items_account_id'),
            'retained_account_id' => $retained ?? collect([22, 21])->first(fn ($id) => Account::whereKey($id)->where('is_group', false)->exists()),
            'exclude_empty_accounts' => false,
            'exclude_empty_items' => false,
            'carry_papers' => true,
            'close_previous' => false,
        ];
    }

    /**
     * ينفّذ التدوير من السنة المفتوحة حالياً (قاعدة الاتصال company) إلى السنة التالية.
     *
     * @return array{year: CompanyYear, created: bool, journal_id: ?int, invoices: int, stock_value: float, profit: float,
     *               accounts: int, papers: int, skipped_negative: int, excluded_accounts: int, excluded_items: int}
     */
    public function run(CompanyYear $from, array $o): array
    {
        $o += self::defaults($from);
        $this->validate($from, $o);

        $snapshot = $this->snapshot($from, $o);
        $target = CompanyYear::where('company_id', $from->company_id)->where('fiscal_year', $from->fiscal_year + 1)->first();
        $created = ! $target;

        try {
            if ($created) {
                $target = CompanyYear::create(['company_id' => $from->company_id, 'fiscal_year' => $from->fiscal_year + 1]);
                try {
                    $this->databases->create($target, false);
                    $this->copyCards($from, $target, $snapshot);
                } catch (\Throwable $e) {
                    $this->databases->drop($target->db_name);
                    $target->delete();
                    throw $e;
                }
            } else {
                $this->databases->connect($target->db_name);
            }

            app()->instance(CurrentCompany::class, new CurrentCompany($target));
            $result = DB::connection(CompanyDatabase::CONNECTION)->transaction(fn () => $this->generate($from, $target, $snapshot, $o, $created));
        } finally {
            $this->databases->connect($from->db_name);
            app()->instance(CurrentCompany::class, new CurrentCompany($from));
        }

        if ($o['close_previous']) {
            $from->update(['is_closed' => true]);
        }
        Setting::put('retained_earnings_account_id', (int) $o['retained_account_id']);

        return $result + ['year' => $target->fresh(), 'created' => $created,
            'excluded_accounts' => count($snapshot['excluded_accounts']), 'excluded_items' => count($snapshot['excluded_items'])];
    }

    /** هل تغيّرت حركات السنة السابقة بعد آخر تدوير؟ (للتنبيه بإعادة التدوير) */
    public function staleSince(CompanyYear $from): ?string
    {
        $target = CompanyYear::where('company_id', $from->company_id)->where('fiscal_year', $from->fiscal_year + 1)->first();
        if (! $target || ! $this->databases->exists($target->db_name)) {
            return null;
        }
        $row = DB::connection(CompanyDatabase::CONNECTION)->selectOne(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(value, '$.at')) AS at FROM `{$target->db_name}`.settings WHERE `key` = 'rotation'");
        if (! $row?->at) {
            return null;
        }
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $last = max((string) $db->table('journals')->max('updated_at'), (string) $db->table('invoices')->max('updated_at'),
            (string) $db->table('journals_bak')->max('bak_date'), (string) $db->table('invoices_bak')->max('bak_date'));

        return $last > $row->at ? $row->at : null;
    }

    private function validate(CompanyYear $from, array $o): void
    {
        if ((int) app(CurrentCompany::class)->year->id !== (int) $from->id) {
            throw new InvalidArgumentException('افتح السنة التي تريد تدويرها أولاً.');
        }
        if (! isset(self::PRICE_BASES[$o['price_basis']])) {
            throw new InvalidArgumentException('اختر أسعار المواد.');
        }
        $end = (string) $o['end_date'];
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $end < $from->start_date->toDateString() || $end > $from->end_date->toDateString()) {
            throw new InvalidArgumentException('تاريخ نهاية الدورة يجب أن يكون ضمن السنة المالية '.$from->fiscal_year.'.');
        }
        foreach (['retained_account_id' => 'حساب الأرباح المدورة', 'items_account_id' => 'حساب المواد الجاهزة للبيع'] as $key => $label) {
            $account = Account::find((int) $o[$key]);
            if (! $account || $account->is_group) {
                throw new InvalidArgumentException("{$label}: اختر حساباً فرعياً موجوداً.");
            }
            if (! in_array((int) $account->final_account, [3, 4], true)) {
                throw new InvalidArgumentException("{$label}: يجب أن يكون من حسابات الميزانية.");
            }
        }
        if ((int) $o['retained_account_id'] === (int) $o['items_account_id']) {
            throw new InvalidArgumentException('حساب الأرباح المدورة غير حساب المواد.');
        }
        if (! InvoiceType::whereJsonContains('allowed_kinds', Invoice::OPENING)->exists()) {
            throw new InvalidArgumentException('لا يوجد تصميم فاتورة يسمح بنوع "أرصدة بداية"؛ أضفه في اعدادات الفواتير.');
        }
    }

    /** كل ما يلزم من السنة السابقة قبل الانتقال إلى قاعدة السنة الجديدة. */
    private function snapshot(CompanyYear $from, array $o): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $end = $o['end_date'];

        // أرصدة حسابات الميزانية لكل عملة حتى نهاية الدورة
        $sheet = Account::where('is_group', false)->whereIn('final_account', [3, 4])->pluck('id')->all();
        $balances = $db->table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->where('j.date', '<=', $end)
            ->groupBy('l.account_id', 'l.currency_id')
            ->selectRaw('l.account_id, l.currency_id, SUM(l.amount) AS amount, SUM(l.amount_local) AS local')
            ->get();
        $nonZero = [];
        foreach ($balances as $b) {
            if (abs((float) $b->amount) >= 0.005 || abs((float) $b->local) >= 0.005) {
                $nonZero[(int) $b->account_id] = true;
            }
        }

        // كميات آخر المدة لكل مستودع، والسعر حسب الاختيار
        $stock = [];
        $negative = 0;
        foreach ($db->table('stores')->orderBy('id')->pluck('id') as $store) {
            foreach (Inventory::quantities($end, (int) $store) as $item => $qty) {
                $qty = round($qty, 4);
                if ($qty > 0) {
                    $stock[(int) $store][(int) $item] = $qty;
                } elseif ($qty < 0) {
                    $negative++;
                }
            }
        }
        $prices = match ($o['price_basis']) {
            'avg' => Inventory::averages($end),
            'last' => $db->table('items')->pluck('last_cost', 'id')->all(),
            'regular' => $db->table('items')->pluck('regular_price', 'id')->all(),
            'inventory' => $db->table('items')->pluck('inventory_price', 'id')->all(),
            default => [],
        };

        $excludedAccounts = $o['exclude_empty_accounts'] ? $this->emptyAccounts($nonZero, $o) : [];
        $excludedItems = $o['exclude_empty_items'] ? $this->emptyItems($stock) : [];

        return [
            'end' => $end, 'sheet' => array_flip($sheet), 'balances' => $balances, 'stock' => $stock, 'negative' => $negative,
            'prices' => array_map('floatval', $prices), 'excluded_accounts' => $excludedAccounts, 'excluded_items' => $excludedItems,
        ];
    }

    /** الحسابات الفرعية بلا رصيد ولا مرجع في البطاقات أو الإعدادات. */
    private function emptyAccounts(array $nonZero, array $o): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $used = [(int) $o['retained_account_id'] => true, (int) $o['items_account_id'] => true];

        foreach ($this->copiedTables() as $table) {
            foreach ($this->columns($db->getDatabaseName(), $table) as $column) {
                if (preg_match('/account_id$/', $column) && ! ($table === 'accounts' && $column === 'id')) {
                    foreach ($db->table($table)->whereNotNull($column)->distinct()->pluck($column) as $id) {
                        $used[(int) $id] = true;
                    }
                }
            }
        }
        foreach ($db->table('settings')->get() as $s) {
            if (! str_contains($s->key, 'account')) {
                continue;
            }
            $decoded = ['v' => json_decode((string) $s->value, true)];
            array_walk_recursive($decoded, function ($v) use (&$used) {
                if (is_numeric($v)) {
                    $used[(int) $v] = true;
                }
            });
        }

        return Account::where('is_group', false)->pluck('id')
            ->filter(fn ($id) => ! isset($nonZero[$id]) && ! isset($used[$id]))->values()->all();
    }

    /** المواد المخزنية بلا رصيد في أي مستودع ولا تدخل مكوّناً في غيرها. */
    private function emptyItems(array $stock): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $held = [];
        foreach ($stock as $items) {
            foreach ($items as $id => $q) {
                $held[$id] = true;
            }
        }
        $used = array_flip(array_map('intval', array_merge(
            $db->table('item_components')->pluck('component_item_id')->all(),
            $db->table('recipe_lines')->pluck('item_id')->all(),
            $db->table('item_bonuses')->pluck('bonus_item_id')->all(),
        )));

        return $db->table('items as i')->join('item_types as t', 't.id', '=', 'i.item_type_id')
            ->whereIn('t.behavior', ['stock', 'raw'])->pluck('i.id')->map(fn ($v) => (int) $v)
            ->filter(fn ($id) => ! isset($held[$id]) && ! isset($used[$id]))->values()->all();
    }

    /** جداول البطاقات والإعدادات التي تُنقل. */
    private function copiedTables(): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);

        return collect($db->select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ?', [$db->getDatabaseName(), 'BASE TABLE']))
            ->pluck('t')->reject(fn ($t) => str_ends_with($t, '_bak') || in_array($t, self::MOVEMENT_TABLES, true))->values()->all();
    }

    private function columns(string $schema, string $table): array
    {
        return array_column(DB::connection(CompanyDatabase::CONNECTION)->select(
            'SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$schema, $table]), 'c');
    }

    /** ينسخ البطاقات والإعدادات من القاعدة السابقة إلى الجديدة (القاعدة الجديدة مفتوحة الآن على الاتصال). */
    private function copyCards(CompanyYear $from, CompanyYear $to, array $snapshot): void
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $old = $from->db_name;
        $new = $to->db_name;
        $tables = collect($db->select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$old]))->pluck('t')->all();
        $accounts = implode(',', array_map('intval', $snapshot['excluded_accounts'])) ?: '0';
        $items = implode(',', array_map('intval', $snapshot['excluded_items'])) ?: '0';

        $db->statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                if (str_ends_with($table, '_bak') || in_array($table, self::MOVEMENT_TABLES, true)) {
                    continue;
                }
                $cols = array_values(array_intersect($this->columns($new, $table), $this->columns($old, $table)));
                if (! $cols) {
                    continue;
                }
                $list = implode(',', array_map(fn ($c) => "`{$c}`", $cols));
                $where = match (true) {
                    $table === 'accounts' => "WHERE id NOT IN ({$accounts})",
                    $table === 'items' => "WHERE id NOT IN ({$items})",
                    in_array($table, self::ITEM_OWNED, true) => "WHERE item_id NOT IN ({$items})",
                    default => '',
                };
                $db->statement("DELETE FROM `{$new}`.`{$table}`");
                $db->statement("INSERT INTO `{$new}`.`{$table}` ({$list}) SELECT {$list} FROM `{$old}`.`{$table}` {$where}");
            }
        } finally {
            $db->statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        // الأرصدة تُبنى من قيد البداية، والفترة المحاسبية للسنة الجديدة
        $db->table('accounts')->update(['balance' => 0]);
        Setting::put('period_start', $to->start_date->toDateString());
        Setting::put('period_end', $to->end_date->toDateString());
        $db->table('user_settings')->whereNotNull('period_from')->update(['period_from' => $to->start_date->toDateString()]);
        $db->table('user_settings')->whereNotNull('period_to')->update(['period_to' => $to->end_date->toDateString()]);
    }

    /** مستندات أول المدة وقيد الأرصدة والأوراق في قاعدة السنة الجديدة (المفتوحة الآن). */
    private function generate(CompanyYear $from, CompanyYear $to, array $s, array $o, bool $created): array
    {
        $date = $to->start_date->toDateString();
        $previous = Setting::get('rotation', []);

        // إعادة التدوير: يُحذف ما ولّده التدوير السابق
        if (! empty($previous['journal_id']) && ($j = Journal::find($previous['journal_id']))) {
            Ledger::delete($j);
        }
        foreach (Invoice::whereIn('id', $previous['invoice_ids'] ?? [])->get() as $inv) {
            InvoiceService::delete($inv);
        }

        // مستند أرصدة بداية لكل مستودع
        $type = InvoiceType::whereJsonContains('allowed_kinds', Invoice::OPENING)->orderBy('id')->first();
        $local = Currency::local();
        $existing = \App\Models\Company\Item::pluck('id')->flip();
        $invoiceIds = [];
        foreach ($s['stock'] as $store => $items) {
            $lines = [];
            foreach ($items as $item => $qty) {
                if (! isset($existing[$item])) {
                    continue;
                }
                $price = $o['price_basis'] === 'none' ? 0.0 : round((float) ($s['prices'][$item] ?? 0), 4);
                $lines[] = ['item_id' => $item, 'unit_no' => 1, 'qty' => $qty, 'price' => max(0, $price)];
            }
            if (! $lines) {
                continue;
            }
            $invoice = InvoiceService::save(new Invoice, $type, [
                'kind' => Invoice::OPENING, 'date' => $date, 'store_id' => $store, 'currency_id' => $local->id, 'rate' => 1,
                'notes' => 'رصيد بداية العام (تدوير الميزانية)',
            ], $lines);
            $invoiceIds[] = $invoice->id;
        }
        $stockValue = round((float) InvoiceLine::whereIn('invoice_id', $invoiceIds ?: [0])->whereNull('parent_line_id')->sum('value'), 4);

        // قيد أرصدة بداية المدة
        $carried = Account::where('is_group', false)->pluck('id')->flip();
        $itemsAccount = (int) $o['items_account_id'];
        $retained = (int) $o['retained_account_id'];
        $lines = [];
        $sum = 0.0;
        $accounts = [];
        foreach ($s['balances'] as $b) {
            $id = (int) $b->account_id;
            if (! isset($s['sheet'][$id]) || ! isset($carried[$id]) || $id === $itemsAccount) {
                continue;
            }
            $amount = round((float) $b->amount, 4);
            $localAmount = round((float) $b->local, 4);
            if ((int) $b->currency_id === $local->id || abs($amount) < 0.0001) {
                [$amount, $rate, $currency] = [$localAmount, 1.0, $local->id];
            } else {
                [$rate, $currency] = [$localAmount / $amount, (int) $b->currency_id];
            }
            if (abs($amount) < 0.005) {
                continue;
            }
            $lines[] = ['account_id' => $id, 'amount' => $amount, 'currency_id' => $currency, 'rate' => $rate, 'notes' => 'رصيد أول المدة'];
            $sum += round(round($amount, 4) * $rate, 4);
            $accounts[$id] = true;
        }
        if (abs($stockValue) >= 0.005) {
            $lines[] = ['account_id' => $itemsAccount, 'amount' => $stockValue, 'notes' => 'بضاعة آخر المدة السابقة'];
            $sum += $stockValue;
            $accounts[$itemsAccount] = true;
        }
        $profit = round(-$sum, 4);   // سالب الفرق: دائن = ربح
        if (abs($profit) >= 0.005) {
            $lines[] = ['account_id' => $retained, 'amount' => $profit, 'notes' => 'تحويل أرباح وخسائر الدورة السابقة'];
        }

        $journalId = null;
        if (count($lines) >= 2) {
            $journal = Ledger::post(new Journal([
                'kind' => Journal::OPENING, 'date' => $date, 'currency_id' => $local->id, 'rate' => 1,
                'notes' => 'قيد أرصدة بداية المدة (تدوير الميزانية من '.$from->fiscal_year.')', 'source_type' => 'rotation',
            ]), $lines);
            $journalId = $journal->id;
        }

        $papers = $created && $o['carry_papers'] ? $this->carryPapers($from, $to) : 0;

        Setting::put('rotation', [
            'from' => $from->db_name, 'end_date' => $s['end'], 'price_basis' => $o['price_basis'],
            'journal_id' => $journalId, 'invoice_ids' => $invoiceIds, 'at' => now()->toDateTimeString(),
        ]);

        return [
            'journal_id' => $journalId, 'invoices' => count($invoiceIds), 'stock_value' => $stockValue,
            'profit' => -$profit, 'accounts' => count($accounts), 'papers' => $papers, 'skipped_negative' => $s['negative'],
        ];
    }

    /** أوراق القبض والدفع ذات الأسطر القائمة (غير المسددة): رصيد حسابها انتقل بقيد البداية، فتُنقل بلا قيد. */
    private function carryPapers(CompanyYear $from, CompanyYear $to): int
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $old = $from->db_name;
        $new = $to->db_name;
        $open = "SELECT DISTINCT paper_id FROM `{$old}`.paper_lines WHERE status = 0";

        $paperCols = array_values(array_diff(array_intersect($this->columns($new, 'papers'), $this->columns($old, 'papers')), ['journal_id']));
        $list = implode(',', array_map(fn ($c) => "`{$c}`", $paperCols));
        $n = $db->affectingStatement("INSERT INTO `{$new}`.papers ({$list}) SELECT {$list} FROM `{$old}`.papers WHERE id IN ({$open})");

        $lineCols = array_values(array_diff(array_intersect($this->columns($new, 'paper_lines'), $this->columns($old, 'paper_lines')),
            ['settled_at', 'settle_cash_account_id', 'settle_journal_id']));
        $list = implode(',', array_map(fn ($c) => "`{$c}`", $lineCols));
        $db->statement("INSERT INTO `{$new}`.paper_lines ({$list}) SELECT {$list} FROM `{$old}`.paper_lines WHERE status = 0");
        $db->statement("UPDATE `{$new}`.papers p SET total = (SELECT COALESCE(SUM(amount), 0) FROM `{$new}`.paper_lines l WHERE l.paper_id = p.id)");

        return $n;
    }
}
