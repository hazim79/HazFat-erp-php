<?php

namespace App\Support\Transfer;

use App\Models\Company\Account;
use App\Models\Company\CostCenter;
use App\Models\Company\Currency;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemComponent;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\Paper;
use App\Models\Company\PaperLine;
use App\Models\Company\Store;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use App\Support\Inventory\InvoiceService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use ZipArchive;

/**
 * نقل الحركة من فرع شركة وإليه (Transuction في النظام المرجعي).
 * التصدير: فواتير وقيود يدوية وأوراق قبض ودفع وتسديداتها لفترة إلى ملف مضغوط فيه JSON، ومعها بطاقات الحسابات
 * والمواد (ومكوّنات المجمّعة منها) والمستودعات التي تستعملها.
 * الاستيراد: تُحفظ المستندات في هذه القاعدة عبر محرك الفواتير والقيود (بأرقام جديدة وترحيل وكلفة)، ويُسجَّل كل مستند
 * استُورد فلا يتكرر إن استُورد الملف نفسه ثانية.
 */
final class BranchTransfer
{
    public const FORMAT = 'hazfat-transfer';

    public const VERSION = 1;

    /** القيود اليدوية التي تُنقل (قيود الفواتير تُولَّد من الفواتير، وقيود الأوراق من بطاقاتها). */
    public const JOURNAL_KINDS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 13, 15, 16];

    private const INVOICE_HEADER = ['kind', 'book_id', 'doc_no', 'date', 'account_id', 'store_id', 'to_store_id', 'cash_account_id', 'pay_type',
        'price_level', 'discount_type', 'discount_value', 'discount_account_id', 'tax_account_id', 'expense_amount', 'expense_debit_account_id',
        'expense_credit_account_id', 'paid_amount', 'currency_id', 'rate', 'cost_center_id', 'salesman_account_id', 'recipe_id',
        'recipe_multiplier', 'due_date', 'notes'];

    private const INVOICE_LINE = ['item_id', 'unit_no', 'qty', 'price', 'line_discount', 'direction', 'store_id', 'expiry_date',
        'serial_number', 'is_bonus', 'notes'];

    private const JOURNAL_HEADER = ['kind', 'doc_no', 'date', 'account_id', 'cash_account_id', 'currency_id', 'rate', 'cost_center_id',
        'person_name', 'cheque_no', 'notes'];

    private const JOURNAL_LINE = ['account_id', 'contra_account_id', 'amount', 'currency_id', 'rate', 'notes', 'cost_center_id'];

    private const PAPER_HEADER = ['kind', 'date', 'account_id', 'papers_account_id', 'cost_center_id', 'currency_id', 'rate', 'guarantor', 'notes'];

    private const PAPER_LINE = ['line_no', 'number', 'bank', 'amount', 'due_date', 'notes'];

    /** ترتيب الاستيراد في اليوم الواحد: الإدخال قبل الإخراج، كما في محرك الكلفة. */
    private const KIND_ORDER = [4 => 0, 1 => 1, 11 => 2, 2 => 3, 8 => 4, 7 => 5, 3 => 6, 12 => 7, 0 => 8];

    public static function directory(string $direction): string
    {
        $db = app(CurrentCompany::class)->year->db_name;
        CompanyDatabase::assertName($db);

        return storage_path("app/transfers/{$db}/{$direction}");
    }

    // ───────────────────────────── التصدير ─────────────────────────────

    /**
     * @param  array{from:string, to:string, invoices?:bool, journals?:bool, opening?:bool, only_new?:bool, store_id?:int|null}  $o
     * @return array{file:string, invoices:int, journals:int, papers:int, settles:int}
     */
    public static function export(array $o): array
    {
        $o += ['invoices' => true, 'journals' => true, 'opening' => false, 'only_new' => true, 'store_id' => null];
        if (empty($o['from']) || empty($o['to']) || $o['from'] > $o['to']) {
            throw new InvalidArgumentException('حدد الفترة.');
        }
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $year = app(CurrentCompany::class)->year;
        $imported = fn (string $type) => $db->table('transfer_links')->where('doc_type', $type)->select('local_id');
        $exported = fn (string $type) => $db->table('transfer_exports')->where('doc_type', $type)->select('doc_id');

        $invoices = collect();
        if ($o['invoices']) {
            $invoices = Invoice::with(['lines' => fn ($q) => $q->whereNull('parent_line_id')->orderBy('line_no')])
                ->whereBetween('date', [$o['from'], $o['to']])
                ->when(! $o['opening'], fn ($q) => $q->where('kind', '!=', Invoice::OPENING))
                ->when($o['store_id'], fn ($q) => $q->where(fn ($w) => $w->where('store_id', $o['store_id'])->orWhere('to_store_id', $o['store_id'])))
                ->whereNotIn('id', $imported('invoice'))
                ->when($o['only_new'], fn ($q) => $q->whereNotIn('id', $exported('invoice')))
                ->orderBy('date')->orderBy('id')->get();
        }
        $journals = collect();
        if ($o['journals']) {
            $kinds = array_values(array_diff(self::JOURNAL_KINDS, $o['opening'] ? [] : [Journal::OPENING]));
            $journals = Journal::with('lines')->whereIn('kind', $kinds)->whereBetween('date', [$o['from'], $o['to']])
                ->whereNotIn('id', $imported('journal'))
                ->when($o['only_new'], fn ($q) => $q->whereNotIn('id', $exported('journal')))
                ->orderBy('date')->orderBy('id')->get();
        }
        $papers = collect();
        $settles = collect();
        if ($o['journals']) {
            $papers = Paper::with('lines')->whereBetween('date', [$o['from'], $o['to']])
                ->whereNotIn('id', $imported('paper'))
                ->when($o['only_new'], fn ($q) => $q->whereNotIn('id', $exported('paper')))
                ->orderBy('date')->orderBy('id')->get();
            $settles = Journal::with('lines')->where('kind', Journal::PAPERS_SETTLE)->where('source_type', 'paper_line')
                ->whereBetween('date', [$o['from'], $o['to']])
                ->whereNotIn('id', $imported('settle'))
                ->when($o['only_new'], fn ($q) => $q->whereNotIn('id', $exported('settle')))
                ->orderBy('date')->orderBy('id')->get();
        }
        if ($invoices->isEmpty() && $journals->isEmpty() && $papers->isEmpty() && $settles->isEmpty()) {
            throw new InvalidArgumentException('لا توجد حركات للتصدير بهذه الشروط.');
        }
        $payments = $db->table('invoice_payments')->whereIn('invoice_id', $invoices->pluck('id')->all() ?: [0])->get()->groupBy('invoice_id');

        $payload = [
            'format' => self::FORMAT, 'version' => self::VERSION,
            'source' => ['db' => $year->db_name, 'name' => $year->company->name.' '.$year->fiscal_year, 'exported_at' => now()->toDateTimeString(),
                'from' => $o['from'], 'to' => $o['to']],
            'invoices' => $invoices->map(fn (Invoice $i) => [
                'id' => $i->id, 'serial_no' => $i->serial_no, 'invoice_type_id' => $i->invoice_type_id,
                'header' => self::pick($i->getAttributes(), self::INVOICE_HEADER),
                'lines' => $i->lines->map(fn ($l) => self::pick($l->getAttributes(), self::INVOICE_LINE))->values()->all(),
                'payments' => ($payments[$i->id] ?? collect())->map(fn ($p) => ['payment_method_id' => $p->payment_method_id, 'account_id' => $p->account_id, 'amount' => (float) $p->amount])->values()->all(),
                'net' => (float) $i->net,
            ])->values()->all(),
            'journals' => $journals->map(fn (Journal $j) => [
                'id' => $j->id, 'serial_no' => $j->serial_no,
                'header' => self::pick($j->getAttributes(), self::JOURNAL_HEADER),
                'lines' => $j->lines->map(fn ($l) => self::pick($l->getAttributes(), self::JOURNAL_LINE))->values()->all(),
            ])->values()->all(),
            'papers' => $papers->map(fn (Paper $p) => [
                'id' => $p->id, 'serial_no' => $p->serial_no,
                'header' => self::pick($p->getAttributes(), self::PAPER_HEADER),
                'lines' => $p->lines->map(fn ($l) => self::pick($l->getAttributes(), self::PAPER_LINE))->values()->all(),
                'journal' => $p->journal_id ? Journal::with('lines')->find($p->journal_id)?->lines
                    ->map(fn ($l) => self::pick($l->getAttributes(), self::JOURNAL_LINE))->values()->all() : [],
            ])->values()->all(),
            'settles' => $settles->map(function (Journal $j) {
                $line = PaperLine::find($j->source_id);

                return [
                    'id' => $j->id, 'serial_no' => $j->serial_no, 'paper_id' => $line?->paper_id, 'line_no' => $line?->line_no,
                    'line' => $line ? ['status' => $line->status, 'settled_at' => $line->settled_at?->toDateString(),
                        'settle_cash_account_id' => $line->settle_cash_account_id, 'commission' => (float) $line->commission,
                        'commission_account_id' => $line->commission_account_id] : null,
                    'header' => self::pick($j->getAttributes(), self::JOURNAL_HEADER),
                    'lines' => $j->lines->map(fn ($l) => self::pick($l->getAttributes(), self::JOURNAL_LINE))->values()->all(),
                ];
            })->filter(fn ($s) => $s['paper_id'])->values()->all(),
        ];
        $payload['cards'] = self::cards($payload);

        $dir = self::directory('out');
        File::ensureDirectoryExists($dir);
        $name = 'transfer_'.$year->db_name.'_'.str_replace('-', '', $o['from']).'_'.str_replace('-', '', $o['to']).'_'.now()->format('His').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($dir.'/'.$name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new InvalidArgumentException('تعذّر إنشاء ملف التصدير.');
        }
        $zip->addFromString('transfer.json', json_encode($payload, JSON_UNESCAPED_UNICODE));
        $zip->close();

        $counts = ['invoices' => $invoices->count(), 'journals' => $journals->count(), 'papers' => $papers->count(), 'settles' => count($payload['settles'])];
        $logId = $db->table('transfer_log')->insertGetId([
            'direction' => 'out', 'file_name' => $name, 'source_db' => $year->db_name, 'source_name' => $payload['source']['name'],
            'from_date' => $o['from'], 'to_date' => $o['to'], 'counts' => json_encode($counts), 'user_id' => Auth::id(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([['invoice', $invoices], ['journal', $journals], ['paper', $papers], ['settle', $settles]] as [$type, $docs]) {
            foreach ($docs->pluck('id')->chunk(500) as $chunk) {
                $db->table('transfer_exports')->upsert($chunk->map(fn ($id) => ['doc_type' => $type, 'doc_id' => $id, 'log_id' => $logId, 'exported_at' => now()])->all(),
                    ['doc_type', 'doc_id'], ['log_id', 'exported_at']);
            }
        }

        return ['file' => $name] + $counts;
    }

    /** بطاقات الحسابات (مع أصولها) والمواد ووحداتها والمستودعات والمشاريع والعملات التي تستعملها المستندات. */
    private static function cards(array $payload): array
    {
        $accounts = $items = $stores = $centers = $currencies = [];
        foreach ($payload['invoices'] as $i) {
            foreach (['account_id', 'cash_account_id', 'discount_account_id', 'tax_account_id', 'expense_debit_account_id', 'expense_credit_account_id', 'salesman_account_id'] as $c) {
                $accounts[] = $i['header'][$c] ?? null;
            }
            $stores[] = $i['header']['store_id'] ?? null;
            $stores[] = $i['header']['to_store_id'] ?? null;
            $centers[] = $i['header']['cost_center_id'] ?? null;
            $currencies[] = $i['header']['currency_id'] ?? null;
            foreach ($i['lines'] as $l) {
                $items[] = $l['item_id'];
                $stores[] = $l['store_id'] ?? null;
            }
            foreach ($i['payments'] as $p) {
                $accounts[] = $p['account_id'];
            }
        }
        foreach ($payload['journals'] as $j) {
            $accounts[] = $j['header']['account_id'] ?? null;
            $accounts[] = $j['header']['cash_account_id'] ?? null;
            $centers[] = $j['header']['cost_center_id'] ?? null;
            $currencies[] = $j['header']['currency_id'] ?? null;
            foreach ($j['lines'] as $l) {
                $accounts[] = $l['account_id'];
                $accounts[] = $l['contra_account_id'] ?? null;
                $centers[] = $l['cost_center_id'] ?? null;
                $currencies[] = $l['currency_id'] ?? null;
            }
        }
        foreach ($payload['papers'] as $p) {
            $accounts[] = $p['header']['account_id'];
            $accounts[] = $p['header']['papers_account_id'];
            $centers[] = $p['header']['cost_center_id'] ?? null;
            $currencies[] = $p['header']['currency_id'] ?? null;
        }
        foreach ($payload['settles'] as $st) {
            $accounts[] = $st['line']['settle_cash_account_id'] ?? null;
            $accounts[] = $st['line']['commission_account_id'] ?? null;
        }
        foreach (array_merge(array_column($payload['papers'], 'journal'), array_column($payload['settles'], 'lines')) as $lines) {
            foreach ($lines as $l) {
                $accounts[] = $l['account_id'];
                $currencies[] = $l['currency_id'] ?? null;
            }
        }
        $ids = fn (array $v) => array_values(array_unique(array_filter(array_map('intval', $v))));

        // المواد المجمّعة والوجبات: مكوّناتها (بكل المستويات) معها
        $items = $ids($items);
        for ($depth = 0, $new = $items; $new && $depth < 6; $depth++) {
            $new = array_values(array_diff(ItemComponent::whereIn('item_id', $new)->pluck('component_item_id')->map(fn ($v) => (int) $v)->all(), $items));
            $items = array_merge($items, $new);
        }
        $components = ItemComponent::whereIn('item_id', $items)->orderBy('line_no')->get()->groupBy('item_id');

        // الحسابات مع سلسلة أصولها لإنشائها في الفرع الآخر إن نقصت
        $all = Account::get(['id', 'parent_id', 'name', 'is_group', 'final_account', 'currency_id'])->keyBy('id');
        $wanted = [];
        foreach ($ids($accounts) as $id) {
            for ($guard = 0; $id && isset($all[$id]) && ! isset($wanted[$id]) && $guard < 64; $guard++) {
                $wanted[$id] = true;
                $id = $all[$id]->parent_id;
            }
        }

        return [
            'accounts' => $all->only(array_keys($wanted))->map(fn ($a) => $a->only(['id', 'parent_id', 'name', 'is_group', 'final_account', 'currency_id']))->values()->all(),
            'items' => Item::with('units')->whereIn('id', $items)->get()->map(fn ($i) => [
                'id' => $i->id, 'name' => $i->name, 'code' => $i->code, 'item_type_id' => $i->item_type_id,
                'units' => $i->units->map(fn ($u) => ['unit_no' => $u->unit_no, 'name' => $u->name, 'factor' => (float) $u->factor])->values()->all(),
                'components' => ($components[$i->id] ?? collect())->map(fn ($c) => ['component_item_id' => $c->component_item_id,
                    'unit_no' => $c->unit_no, 'qty' => (float) $c->qty, 'notes' => $c->notes])->values()->all(),
            ])->all(),
            'stores' => Store::whereIn('id', $ids($stores))->get(['id', 'name'])->toArray(),
            'cost_centers' => CostCenter::whereIn('id', $ids($centers))->get(['id', 'name'])->toArray(),
            'currencies' => Currency::whereIn('id', $ids($currencies))->get(['id', 'name', 'rate', 'decimals'])->toArray(),
        ];
    }

    private static function pick(array $row, array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $v = $row[$k] ?? null;
            $out[$k] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        }
        if (isset($out['date'])) {
            $out['date'] = substr((string) $out['date'], 0, 10);
        }
        if (isset($out['due_date'])) {
            $out['due_date'] = substr((string) $out['due_date'], 0, 10);
        }

        return $out;
    }

    // ───────────────────────────── الاستيراد ─────────────────────────────

    /** يقرأ ملف النقل ويتحقق من صيغته. */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('الملف ليس ملف نقل حركة (zip).');
        }
        $stat = $zip->statName('transfer.json');
        if (! $stat || $stat['size'] > 200 * 1024 * 1024) {
            $zip->close();
            throw new InvalidArgumentException('الملف لا يحوي حركة منقولة من HazFat.');
        }
        $json = $zip->getFromName('transfer.json');
        $zip->close();
        $data = json_decode((string) $json, true);
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! is_array($data['invoices'] ?? null)
            || ! is_array($data['journals'] ?? null) || ! is_array($data['cards'] ?? null) || ! isset($data['source']['db'])) {
            throw new InvalidArgumentException('الملف لا يحوي حركة منقولة من HazFat.');
        }
        if ((int) ($data['version'] ?? 0) > self::VERSION) {
            throw new InvalidArgumentException('الملف من إصدار أحدث من البرنامج؛ حدّث البرنامج أولاً.');
        }
        CompanyDatabase::assertName((string) $data['source']['db']);
        $data['papers'] = is_array($data['papers'] ?? null) ? $data['papers'] : [];
        $data['settles'] = is_array($data['settles'] ?? null) ? $data['settles'] : [];

        return $data;
    }

    /** ملخص قبل الاستيراد: الحركات، وما استُورد سابقاً، والبطاقات الناقصة أو المختلفة. */
    public static function preview(array $data): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $source = (string) $data['source']['db'];
        $done = fn (string $type) => $db->table('transfer_links')->where('source_db', $source)->where('doc_type', $type)->pluck('source_id')->flip();
        $doneInvoices = $done('invoice');
        $doneJournals = $done('journal');
        $donePapers = $done('paper');
        $doneSettles = $done('settle');
        $year = app(CurrentCompany::class)->year;
        $outside = collect($data['invoices'])->concat($data['journals'])->concat($data['papers'])->concat($data['settles'])
            ->filter(fn ($d) => substr((string) ($d['header']['date'] ?? ''), 0, 4) !== (string) $year->fiscal_year)->count();

        $missing = [];
        $different = [];
        $accounts = Account::pluck('name', 'id');
        foreach ($data['cards']['accounts'] as $a) {
            if (! isset($accounts[$a['id']])) {
                $missing[] = 'الحساب '.$a['id'].' '.$a['name'];
            } elseif (trim($accounts[$a['id']]) !== trim((string) $a['name'])) {
                $different[] = 'الحساب '.$a['id'].': هنا "'.$accounts[$a['id']].'" وفي الفرع "'.$a['name'].'"';
            }
        }
        $items = Item::pluck('name', 'id');
        foreach ($data['cards']['items'] as $i) {
            if (! isset($items[$i['id']])) {
                $missing[] = 'المادة '.$i['id'].' '.$i['name'];
            } elseif (trim($items[$i['id']]) !== trim((string) $i['name'])) {
                $different[] = 'المادة '.$i['id'].': هنا "'.$items[$i['id']].'" وفي الفرع "'.$i['name'].'"';
            }
        }
        $stores = Store::pluck('id')->flip();
        foreach ($data['cards']['stores'] as $s) {
            if (! isset($stores[$s['id']])) {
                $missing[] = 'المستودع '.$s['id'].' '.$s['name'];
            }
        }
        $currencies = Currency::pluck('id')->flip();
        foreach ($data['cards']['currencies'] as $c) {
            if (! isset($currencies[$c['id']])) {
                $missing[] = 'العملة '.$c['id'].' '.$c['name'];
            }
        }

        return [
            'source' => $data['source'],
            'same_db' => $source === $year->db_name,
            'invoices' => count($data['invoices']), 'journals' => count($data['journals']),
            'papers' => count($data['papers']), 'settles' => count($data['settles']),
            'already' => collect($data['invoices'])->filter(fn ($i) => isset($doneInvoices[$i['id']]))->count()
                + collect($data['journals'])->filter(fn ($j) => isset($doneJournals[$j['id']]))->count()
                + collect($data['papers'])->filter(fn ($p) => isset($donePapers[$p['id']]))->count()
                + collect($data['settles'])->filter(fn ($p) => isset($doneSettles[$p['id']]))->count(),
            'outside_year' => $outside,
            'missing' => $missing, 'different' => $different,
        ];
    }

    /**
     * @return array{invoices:int, journals:int, papers:int, settles:int, skipped:int, created_cards:int, errors:list<string>}
     */
    public static function import(array $data, string $fileName, bool $createCards = false): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $year = app(CurrentCompany::class)->year;
        $source = (string) $data['source']['db'];
        if ($source === $year->db_name) {
            throw new InvalidArgumentException('هذا الملف صُدِّر من هذه القاعدة نفسها.');
        }
        $created = $createCards ? $db->transaction(fn () => self::createCards($data['cards'])) : 0;

        $logId = $db->table('transfer_log')->insertGetId([
            'direction' => 'in', 'file_name' => mb_substr($fileName, 0, 150), 'source_db' => $source,
            'source_name' => mb_substr((string) ($data['source']['name'] ?? ''), 0, 150),
            'from_date' => $data['source']['from'] ?? null, 'to_date' => $data['source']['to'] ?? null,
            'user_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $done = fn (string $type) => $db->table('transfer_links')->where('source_db', $source)->where('doc_type', $type)->pluck('source_id')->flip();
        $doneInvoices = $done('invoice');
        $doneJournals = $done('journal');
        $label = (string) ($data['source']['name'] ?? $source);
        $result = ['invoices' => 0, 'journals' => 0, 'skipped' => 0, 'created_cards' => $created, 'errors' => []];
        $link = fn (string $type, int $sourceId, int $localId) => $db->table('transfer_links')->insert([
            'source_db' => $source, 'doc_type' => $type, 'source_id' => $sourceId, 'local_id' => $localId, 'log_id' => $logId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $invoices = collect($data['invoices'])->sortBy(fn ($i) => sprintf('%s-%02d-%010d', $i['header']['date'] ?? '', self::KIND_ORDER[(int) ($i['header']['kind'] ?? 0)] ?? 9, (int) $i['id']));
        $types = InvoiceType::orderBy('id')->get();
        foreach ($invoices as $i) {
            if (isset($doneInvoices[(int) $i['id']])) {
                $result['skipped']++;

                continue;
            }
            $kind = (int) ($i['header']['kind'] ?? -1);
            $name = Invoice::kindName($kind).' رقم '.($i['serial_no'] ?? '?');
            try {
                $type = $types->first(fn ($t) => $t->id === (int) ($i['invoice_type_id'] ?? 0) && in_array($kind, $t->allowed_kinds ?? [], true))
                    ?? $types->first(fn ($t) => in_array($kind, $t->allowed_kinds ?? [], true));
                if (! $type) {
                    throw new InvalidArgumentException('لا يوجد تصميم فواتير يسمح بهذا النوع.');
                }
                $header = self::pick($i['header'], self::INVOICE_HEADER);
                $header['doc_no'] = mb_substr((string) ($header['doc_no'] ?: $i['serial_no']), 0, 30);
                $header['notes'] = mb_substr(trim('['.$label.' '.$i['serial_no'].'] '.($header['notes'] ?? '')), 0, 255);
                $header['book_id'] = null;
                $payments = array_values(array_filter($i['payments'] ?? [], fn ($p) => (float) $p['amount'] > 0));
                if ($payments) {
                    $header['_payments'] = array_map(fn ($p) => ['payment_method_id' => (int) $p['payment_method_id'], 'account_id' => (int) $p['account_id'], 'amount' => (float) $p['amount']], $payments);
                    $rest = round((float) ($i['net'] ?? 0) - array_sum(array_column($payments, 'amount')), 4);
                    if ($rest > 0.005) {
                        $header['_payments'][] = ['payment_method_id' => null, 'account_id' => (int) $header['account_id'], 'amount' => $rest, 'credit' => true];
                    }
                }
                $lines = array_map(fn ($l) => self::pick($l, self::INVOICE_LINE), $i['lines'] ?? []);
                $local = $db->transaction(fn () => InvoiceService::save(new Invoice, $type, $header, $lines));
                $link('invoice', (int) $i['id'], $local->id);
                $result['invoices']++;
            } catch (\Throwable $e) {
                $result['errors'][] = $name.' بتاريخ '.($i['header']['date'] ?? '').': '.self::message($e);
            }
        }

        foreach ($data['journals'] as $j) {
            if (isset($doneJournals[(int) $j['id']])) {
                $result['skipped']++;

                continue;
            }
            $kind = (int) ($j['header']['kind'] ?? 0);
            $name = Journal::kindName($kind).' رقم '.($j['serial_no'] ?? '?');
            try {
                if (! in_array($kind, self::JOURNAL_KINDS, true)) {
                    throw new InvalidArgumentException('نوع قيد لا يُنقل.');
                }
                $header = self::pick($j['header'], self::JOURNAL_HEADER);
                $header['doc_no'] = mb_substr((string) ($header['doc_no'] ?: $j['serial_no']), 0, 30);
                $header['notes'] = mb_substr(trim('['.$label.' '.$j['serial_no'].'] '.($header['notes'] ?? '')), 0, 255);
                $journal = new Journal($header + ['source_type' => 'transfer']);
                $lines = array_map(fn ($l) => self::pick($l, self::JOURNAL_LINE), $j['lines'] ?? []);
                $local = $db->transaction(function () use ($journal, $lines) {
                    $journal->amount = array_sum(array_map(fn ($l) => max(0, (float) $l['amount']), $lines));

                    return Ledger::post($journal, $lines);
                });
                $link('journal', (int) $j['id'], $local->id);
                $result['journals']++;
            } catch (\Throwable $e) {
                $result['errors'][] = $name.' بتاريخ '.($j['header']['date'] ?? '').': '.self::message($e);
            }
        }

        // أوراق القبض والدفع: السند بأسطره القائمة وقيده كما في الفرع، ثم التسديدات والمرتجعات
        $donePapers = $done('paper');
        $doneSettles = $done('settle');
        $result['papers'] = 0;
        $result['settles'] = 0;
        foreach ($data['papers'] as $p) {
            if (isset($donePapers[(int) $p['id']])) {
                $result['skipped']++;

                continue;
            }
            $kind = (int) ($p['header']['kind'] ?? 0);
            $name = (Paper::KINDS[$kind] ?? 'سند دين').' رقم '.($p['serial_no'] ?? '?');
            try {
                $local = $db->transaction(function () use ($p, $kind, $label) {
                    $h = self::pick($p['header'], self::PAPER_HEADER);
                    Ledger::assertDate($h['date']);
                    $paper = new Paper($h);
                    $paper->notes = mb_substr(trim('['.$label.' '.$p['serial_no'].'] '.($h['notes'] ?? '')), 0, 255);
                    $paper->serial_no = ((int) Paper::where('kind', $kind)->lockForUpdate()->max('serial_no')) + 1;
                    $paper->total = array_sum(array_map(fn ($l) => (float) $l['amount'], $p['lines'] ?? []));
                    $paper->save();
                    foreach ($p['lines'] ?? [] as $l) {
                        $paper->lines()->create(self::pick($l, self::PAPER_LINE) + ['status' => PaperLine::OPEN]);
                    }
                    $journal = new Journal(['kind' => Journal::PAPERS, 'source_type' => 'paper', 'date' => $paper->date, 'currency_id' => $paper->currency_id,
                        'rate' => $paper->rate, 'amount' => $paper->total, 'cost_center_id' => $paper->cost_center_id, 'account_id' => $paper->account_id,
                        'notes' => $paper->notes ?: Paper::KINDS[$kind].' رقم '.$paper->serial_no]);
                    $journal->source_id = $paper->id;
                    Ledger::post($journal, array_map(fn ($l) => self::pick($l, self::JOURNAL_LINE), $p['journal'] ?? []));
                    $paper->journal_id = $journal->id;
                    $paper->saveQuietly();

                    return $paper;
                });
                $link('paper', (int) $p['id'], $local->id);
                $donePapers[(int) $p['id']] = true;
                $result['papers']++;
            } catch (\Throwable $e) {
                $result['errors'][] = $name.' بتاريخ '.($p['header']['date'] ?? '').': '.self::message($e);
            }
        }
        foreach ($data['settles'] as $st) {
            if (isset($doneSettles[(int) $st['id']])) {
                $result['skipped']++;

                continue;
            }
            $name = 'تسديد سند دين رقم '.($st['serial_no'] ?? '?');
            try {
                $localPaper = $db->table('transfer_links')->where(['source_db' => $source, 'doc_type' => 'paper', 'source_id' => (int) $st['paper_id']])->value('local_id');
                $line = $localPaper ? PaperLine::where('paper_id', $localPaper)->where('line_no', (int) $st['line_no'])->first() : null;
                if (! $line) {
                    throw new InvalidArgumentException('سند الدين الأصلي لم يُستورد بعد؛ استورد ملف الفترة التي أُدخل فيها أولاً.');
                }
                if ($line->status !== PaperLine::OPEN) {
                    throw new InvalidArgumentException('الورقة ليست قائمة هنا.');
                }
                $local = $db->transaction(function () use ($st, $line, $label) {
                    $h = self::pick($st['header'], self::JOURNAL_HEADER);
                    $h['notes'] = mb_substr(trim('['.$label.' '.$st['serial_no'].'] '.($h['notes'] ?? '')), 0, 255);
                    $journal = new Journal($h + ['kind' => Journal::PAPERS_SETTLE, 'source_type' => 'paper_line', 'source_id' => $line->id, 'amount' => $line->amount]);
                    $journal->kind = Journal::PAPERS_SETTLE;
                    Ledger::post($journal, array_map(fn ($l) => self::pick($l, self::JOURNAL_LINE), $st['lines'] ?? []));
                    $s = $st['line'] ?? [];
                    $line->fill([
                        'status' => in_array((int) ($s['status'] ?? 1), [PaperLine::SETTLED, PaperLine::RETURNED], true) ? (int) $s['status'] : PaperLine::SETTLED,
                        'settled_at' => $s['settled_at'] ?? $journal->date, 'settle_journal_id' => $journal->id,
                        'settle_cash_account_id' => $s['settle_cash_account_id'] ?? null, 'commission' => (float) ($s['commission'] ?? 0),
                        'commission_account_id' => $s['commission_account_id'] ?? null,
                    ])->save();

                    return $journal;
                });
                $link('settle', (int) $st['id'], $local->id);
                $result['settles']++;
            } catch (\Throwable $e) {
                $result['errors'][] = $name.' بتاريخ '.($st['header']['date'] ?? '').': '.self::message($e);
            }
        }

        $db->table('transfer_log')->where('id', $logId)->update(['counts' => json_encode(array_diff_key($result, ['errors' => 1]) + ['errors' => count($result['errors'])])]);

        return $result;
    }

    /** ينشئ البطاقات الناقصة من بيانات الملف. */
    private static function createCards(array $cards): int
    {
        $n = 0;
        foreach ($cards['currencies'] ?? [] as $c) {
            if (! Currency::find((int) $c['id'])) {
                Currency::create(['id' => (int) $c['id'], 'name' => mb_substr((string) $c['name'], 0, 50), 'rate' => (float) ($c['rate'] ?: 1),
                    'decimals' => (int) ($c['decimals'] ?? 2), 'is_local' => false]);
                $n++;
            }
        }
        foreach ($cards['stores'] ?? [] as $s) {
            if (! Store::find((int) $s['id'])) {
                Store::create(['id' => (int) $s['id'], 'name' => mb_substr((string) $s['name'], 0, 100)]);
                $n++;
            }
        }
        foreach ($cards['cost_centers'] ?? [] as $c) {
            if (! CostCenter::find((int) $c['id'])) {
                CostCenter::create(['id' => (int) $c['id'], 'name' => mb_substr((string) $c['name'], 0, 100)]);
                $n++;
            }
        }
        // الحسابات: الأصل قبل الفرع
        $accounts = collect($cards['accounts'] ?? [])->keyBy(fn ($a) => (int) $a['id']);
        $depth = function (int $id, int $g = 0) use (&$depth, $accounts): int {
            $p = (int) ($accounts[$id]['parent_id'] ?? 0);

            return $p && $accounts->has($p) && $g < 64 ? $depth($p, $g + 1) + 1 : 0;
        };
        $local = Currency::local()->id;
        foreach ($accounts->sortBy(fn ($a, $id) => $depth($id))->all() as $id => $a) {
            if (Account::find($id)) {
                continue;
            }
            $parent = (int) ($a['parent_id'] ?? 0);
            Account::create([
                'id' => $id, 'parent_id' => $parent && Account::whereKey($parent)->exists() ? $parent : null,
                'name' => mb_substr((string) $a['name'], 0, 150), 'is_group' => (bool) $a['is_group'],
                'final_account' => min(4, max(0, (int) ($a['final_account'] ?? 3))),
                'currency_id' => Currency::whereKey((int) ($a['currency_id'] ?? 0))->exists() ? (int) $a['currency_id'] : $local,
            ]);
            $n++;
        }
        $newItems = [];
        foreach ($cards['items'] ?? [] as $i) {
            if (Item::find((int) $i['id'])) {
                continue;
            }
            $newItems[] = $i;
            Item::create(['id' => (int) $i['id'], 'name' => mb_substr((string) $i['name'], 0, 150), 'code' => $i['code'] ? mb_substr((string) $i['code'], 0, 30) : null,
                'item_type_id' => in_array((int) $i['item_type_id'], [1, 2, 3, 4, 5], true) ? (int) $i['item_type_id'] : 1, 'is_active' => true]);
            foreach ($i['units'] ?? [] as $u) {
                ItemUnit::create(['item_id' => (int) $i['id'], 'unit_no' => (int) $u['unit_no'], 'name' => mb_substr((string) $u['name'], 0, 30), 'factor' => (float) $u['factor'] ?: 1]);
            }
            $n++;
        }
        // مكوّنات المواد المجمّعة والوجبات الجديدة (بعد إنشاء كل المواد)
        foreach ($newItems as $i) {
            foreach (array_values($i['components'] ?? []) as $k => $c) {
                if (Item::whereKey((int) $c['component_item_id'])->exists()) {
                    ItemComponent::create(['item_id' => (int) $i['id'], 'line_no' => $k + 1, 'component_item_id' => (int) $c['component_item_id'],
                        'unit_no' => (int) ($c['unit_no'] ?: 1), 'qty' => (float) $c['qty'], 'notes' => $c['notes'] ? mb_substr((string) $c['notes'], 0, 255) : null]);
                }
            }
        }

        return $n;
    }

    private static function message(\Throwable $e): string
    {
        return $e instanceof InvalidArgumentException ? $e->getMessage() : 'خطأ غير متوقع: '.mb_substr($e->getMessage(), 0, 200);
    }
}
