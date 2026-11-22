<?php

namespace App\Support\Tools;

use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Models\Company\ItemCategory;
use App\Models\Company\Permission;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\Inventory\CostEngine;
use App\Support\Inventory\InvoiceService;
use Illuminate\Support\Facades\DB;

/** صيانة الملفات (Rebuild في النظام المرجعي) لقاعدة السنة المفتوحة. */
final class Maintenance
{
    /** إعادة بناء أرصدة الحسابات من أسطر القيود (RebCust). */
    public static function balances(): string
    {
        $n = Ledger::rebuildBalances();

        return "أُعيد بناء أرصدة الحسابات ({$n} حساباً له حركة).";
    }

    /** إعادة احتساب الكلفة الوسطية وأرصدة المستودعات لكل الحركات (RebBill/RebMatSto). */
    public static function costs(): string
    {
        CostEngine::rebuildAll();

        return 'أُعيد احتساب كلفة المواد وأرصدة المستودعات من كل الحركات.';
    }

    /** إعادة توليد ترتيب الشجرة للحسابات وأصناف المواد (RebCustTree/RebMatTree). */
    public static function trees(): string
    {
        $n = 0;
        foreach ([Account::class, ItemCategory::class] as $model) {
            $table = (new $model)->getTable();
            $rows = DB::connection(CompanyDatabase::CONNECTION)->table($table)->get(['id', 'parent_id', 'tree_code'])->keyBy('id');
            $codes = [];
            $code = function (int $id, int $depth = 0) use (&$code, &$codes, $rows): string {
                if (isset($codes[$id])) {
                    return $codes[$id];
                }
                $segment = str_pad((string) $id, 10, '0', STR_PAD_LEFT);
                $parent = $rows[$id]->parent_id ?? null;
                $codes[$id] = $parent && isset($rows[$parent]) && $depth < 64 ? $code((int) $parent, $depth + 1).'.'.$segment : $segment;

                return $codes[$id];
            };
            foreach ($rows as $id => $row) {
                $new = $code((int) $id);
                if ($new !== $row->tree_code) {
                    DB::connection(CompanyDatabase::CONNECTION)->table($table)->where('id', $id)->update(['tree_code' => $new]);
                    $n++;
                }
            }
        }

        return "أُعيد ترتيب شجرة الحسابات وأصناف المواد ({$n} سجلاً صُحّح).";
    }

    /** إعادة ترحيل قيود الفواتير (يوم محدد أو كل الفواتير) من الفواتير نفسها (RebBillDay/RebDay). */
    public static function repost(?string $date = null): string
    {
        $types = InvoiceType::all()->keyBy('id');
        $n = 0;
        DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($date, $types, &$n) {
            Invoice::whereIn('kind', Invoice::POSTED)->when($date, fn ($q) => $q->whereDate('date', $date))
                ->orderBy('id')->chunkById(200, function ($invoices) use ($types, &$n) {
                    foreach ($invoices as $invoice) {
                        if ($type = $types->get($invoice->invoice_type_id)) {
                            InvoiceService::post($invoice, $type);
                            $n++;
                        }
                    }
                });
        });

        return $date ? "أُعيد ترحيل {$n} فاتورة ليوم {$date}." : "أُعيد ترحيل كل الفواتير ({$n}).";
    }

    /** تحديث بنية القاعدة وجداول التدقيق والصلاحيات إلى آخر إصدار. */
    public static function structure(): string
    {
        app(CompanyDatabase::class)->migrate();
        Permission::syncFromConfig();

        return 'حُدّثت بنية قاعدة البيانات والصلاحيات إلى آخر إصدار.';
    }

    /**
     * فحص سلامة البيانات دون تعديل.
     *
     * @return list<array{0:string,1:string}> [المشكلة، التفاصيل]
     */
    public static function check(): array
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);
        $problems = [];

        foreach ($db->select('SELECT j.id, j.kind, j.serial_no, SUM(l.amount_local) AS diff FROM journals j JOIN journal_lines l ON l.journal_id = j.id
                GROUP BY j.id, j.kind, j.serial_no HAVING ABS(SUM(l.amount_local)) > 0.01') as $r) {
            $problems[] = ['قيد غير متوازن', \App\Models\Company\Journal::kindName((int) $r->kind).' رقم '.$r->serial_no.' — الفرق '.\App\Support\Format::money(abs((float) $r->diff), 2)];
        }
        foreach ($db->select('SELECT DISTINCT l.account_id FROM journal_lines l LEFT JOIN accounts a ON a.id = l.account_id WHERE a.id IS NULL OR a.is_group = 1') as $r) {
            $problems[] = ['حركة على حساب غير موجود أو رئيسي', 'الحساب '.$r->account_id];
        }
        foreach ($db->select('SELECT a.id, a.name, a.balance, COALESCE(t.total, 0) AS total FROM accounts a
                LEFT JOIN (SELECT account_id, SUM(amount_local) AS total FROM journal_lines GROUP BY account_id) t ON t.account_id = a.id
                WHERE ABS(a.balance - COALESCE(t.total, 0)) > 0.01') as $r) {
            $problems[] = ['رصيد حساب لا يطابق حركته', $r->id.' '.$r->name.' — أعد بناء الأرصدة'];
        }
        foreach ($db->select('SELECT i.id, i.kind, i.serial_no FROM invoices i LEFT JOIN journals j ON j.id = i.journal_id
                WHERE i.kind IN ('.implode(',', Invoice::POSTED).') AND i.net <> 0 AND j.id IS NULL') as $r) {
            $problems[] = ['فاتورة بلا قيد', Invoice::kindName((int) $r->kind).' رقم '.$r->serial_no.' — أعد ترحيل الفواتير'];
        }
        foreach ($db->select('SELECT i.id, i.kind, i.serial_no, i.total, COALESCE(SUM(l.value), 0) AS lines_total FROM invoices i
                LEFT JOIN invoice_lines l ON l.invoice_id = i.id AND l.parent_line_id IS NULL
                GROUP BY i.id, i.kind, i.serial_no, i.total HAVING ABS(i.total - COALESCE(SUM(l.value), 0)) > 0.01') as $r) {
            $problems[] = ['مجموع فاتورة لا يطابق أسطرها', Invoice::kindName((int) $r->kind).' رقم '.$r->serial_no];
        }
        foreach ($db->select('SELECT DISTINCT l.item_id FROM invoice_lines l LEFT JOIN items i ON i.id = l.item_id WHERE i.id IS NULL') as $r) {
            $problems[] = ['حركة على مادة غير موجودة', 'المادة '.$r->item_id];
        }
        foreach ($db->select('SELECT a.id, a.name FROM accounts a LEFT JOIN accounts p ON p.id = a.parent_id WHERE a.parent_id IS NOT NULL AND p.id IS NULL') as $r) {
            $problems[] = ['حساب أصله غير موجود', $r->id.' '.$r->name];
        }

        return $problems;
    }
}
