<?php

namespace App\Reports;

use App\Models\Company\Account;
use App\Models\Company\Journal;
use App\Support\CompanyDatabase;
use Illuminate\Database\Query\Builder;
use App\Models\Company\UserSetting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** استعلامات مشتركة لتقارير الحسابات. */
final class Ledger
{
    /** أسطر القيود مع رأسها ومصدرها (للروابط)، دون حسابات درجة سريتها أعلى من درجة المستخدم. */
    public static function lines(): Builder
    {
        $hidden = self::hiddenIds();

        return DB::connection(CompanyDatabase::CONNECTION)->table('journal_lines as l')
            ->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->leftJoin('invoices as inv', function ($join) {
                $join->on('inv.id', '=', 'j.source_id')->where('j.source_type', '=', 'invoice');
            })
            ->when($hidden, fn ($q) => $q->whereNotIn('l.account_id', $hidden));
    }

    /**
     * درجة السرية: الحسابات التي درجتها أعلى من درجة المستخدم لا تظهر في تقاريره (ولا يُقيَّد عليها، كما في محرك القيود).
     * مدير النظام يرى كل شيء.
     *
     * @return int[]
     */
    public static function hiddenIds(): array
    {
        $user = Auth::user();
        if (! $user || $user->is_system_admin) {
            return [];
        }
        $level = (int) (UserSetting::find($user->id)?->security_level ?? 16);

        return Account::where('security_level', '>', $level)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** يرفض حساباً مخفياً عن المستخدم بدرجة السرية. */
    public static function assertVisible(int $accountId): void
    {
        if (in_array($accountId, self::hiddenIds(), true)) {
            throw new InvalidArgumentException("لا تملك صلاحية عرض الحساب {$accountId} (درجة السرية).");
        }
    }

    /** الحسابات الفرعية تحت حساب (أو الحساب نفسه إن كان فرعياً). */
    public static function leafIds(int $accountId): array
    {
        $account = Account::find($accountId);
        if (! $account) {
            throw new InvalidArgumentException("الحساب {$accountId} غير موجود.");
        }
        self::assertVisible($account->id);
        if (! $account->is_group) {
            return [$account->id];
        }

        return array_values(array_diff(Account::where('is_group', false)->where('tree_code', 'like', $account->tree_code.'.%')->pluck('id')->all(), self::hiddenIds()));
    }

    /** رصيد كل حساب فرعي (مجموع المبالغ المحلية) ضمن شروط التاريخ. @return array<int, float> */
    public static function sums(?string $from, ?string $to, ?int $costCenter = null): array
    {
        $q = self::lines();
        if ($from) {
            $q->where('j.date', '>=', $from);
        }
        if ($to) {
            $q->where('j.date', '<=', $to);
        }
        if ($costCenter) {
            $q->where('l.cost_center_id', $costCenter);
        }

        return $q->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.amount_local) AS total')
            ->pluck('total', 'account_id')->map(fn ($v) => (float) $v)->all();
    }

    /** مجموع المدين والدائن لكل حساب فرعي ضمن الفترة. @return array<int, array{debit: float, credit: float}> */
    public static function movements(string $from, string $to, ?int $costCenter = null): array
    {
        $q = self::lines()->whereBetween('j.date', [$from, $to]);
        if ($costCenter) {
            $q->where('l.cost_center_id', $costCenter);
        }

        return $q->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(GREATEST(l.amount_local, 0)) AS debit, SUM(GREATEST(-l.amount_local, 0)) AS credit')
            ->get()->mapWithKeys(fn ($r) => [$r->account_id => ['debit' => (float) $r->debit, 'credit' => (float) $r->credit]])->all();
    }

    public static function docName(object $row): string
    {
        $kind = (int) $row->kind;
        $name = $kind >= Journal::INVOICE_BASE && isset($row->inv_kind)
            ? 'فاتورة '.\App\Models\Company\Invoice::kindName((int) $row->inv_kind)
            : Journal::kindName($kind);
        $serial = $kind >= Journal::INVOICE_BASE && isset($row->inv_serial) ? $row->inv_serial : $row->serial_no;

        return $name.' '.$serial;
    }

    public static function link(object $row): ?string
    {
        return Links::journal((int) $row->kind, (int) $row->journal_id, $row->source_id ? (int) $row->source_id : null,
            isset($row->inv_type) ? (int) $row->inv_type : null);
    }

    /** الحسابات مع مستوياتها في الشجرة. */
    public static function tree(): \Illuminate\Support\Collection
    {
        return Account::whereNotIn('id', self::hiddenIds() ?: [0])->orderBy('tree_code')->get(['id', 'parent_id', 'name', 'is_group', 'tree_code', 'final_account', 'balance'])
            ->each(fn ($a) => $a->level = substr_count($a->tree_code, '.'));
    }

    /** يجمع قيم الحسابات الفرعية إلى آبائها. @param array<int, array<string,float>> $values */
    public static function rollUp(\Illuminate\Support\Collection $tree, array $values, array $keys): array
    {
        $parents = $tree->pluck('parent_id', 'id')->all();
        $out = [];
        foreach ($values as $id => $row) {
            $node = $id;
            $guard = 0;
            while ($node !== null && $guard++ < 64) {
                foreach ($keys as $k) {
                    $out[$node][$k] = ($out[$node][$k] ?? 0) + ($row[$k] ?? 0);
                }
                $node = $parents[$node] ?? null;
            }
        }

        return $out;
    }
}
