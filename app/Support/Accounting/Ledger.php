<?php

namespace App\Support\Accounting;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Journal;
use App\Models\Company\JournalLine;
use App\Models\Company\UserSetting;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use App\Support\Format;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * محرك القيود والأرصدة الآنية (يحاكي حفظ DayH/Day مع UpdateCust في النظام المرجعي):
 * - القيد لا يُحفظ إلا متوازناً بالعملة المحلية.
 * - رصيد كل حساب (accounts.balance) يُحدَّث داخل المعاملة نفسها.
 * - تعديل القيد يحذف أسطره القديمة (تُحفظ في journal_lines_bak) ويكتب الجديدة برقم القيد نفسه.
 */
final class Ledger
{
    /** فرق التوازن المسموح بسبب كسور التحويل بين العملات. */
    private const TOLERANCE = 0.005;

    /**
     * يحفظ رأس القيد وأسطره.
     *
     * @param  array<int, array{account_id:int, amount:float|int|string, contra_account_id?:int|null,
     *         currency_id?:int|null, rate?:float|int|string|null, notes?:string|null, cost_center_id?:int|null}>  $lines
     *         المبلغ بعملة السطر: موجب مدين، سالب دائن.
     */
    public static function post(Journal $journal, array $lines): Journal
    {
        return DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($journal, $lines) {
            $rows = self::prepare($journal, $lines);
            self::assertDate($journal->date?->toDateString());
            // تعديل قيد محفوظ: تاريخه الأصلي أيضاً ضمن ما يُسمح للمستخدم (فلا يُنقل قيد من فترة مقفلة إلى فترته)
            if ($journal->exists && ($original = $journal->getOriginal('date'))) {
                self::assertDate(substr((string) ($original instanceof \DateTimeInterface ? $original->format('Y-m-d') : $original), 0, 10));
            }

            if ($journal->exists) {
                self::removeLines($journal);
            } else {
                $journal->serial_no ??= self::nextSerial((int) $journal->kind);
            }
            $journal->save();

            $touched = [];
            foreach ($rows as $i => $row) {
                $line = new JournalLine($row + ['journal_id' => $journal->id, 'line_no' => $i + 1]);
                $line->save();
                self::adjustBalance($line->account_id, (float) $line->amount_local);
                $touched[$line->account_id] = ($touched[$line->account_id] ?? 0) + (float) $line->amount_local;
            }

            self::assertCreditLimits($touched);

            return $journal;
        });
    }

    /** يحذف القيد ويعكس أثره على الأرصدة. */
    public static function delete(Journal $journal): void
    {
        DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($journal) {
            self::assertDate($journal->date?->toDateString());
            self::removeLines($journal);
            $journal->delete();
        });
    }

    /** سطرا قيد متقابلان: الأول مدين والثاني دائن بالمبلغ نفسه، وكلٌّ مقابل الآخر. */
    public static function pair(int $debit, int $credit, float $amount, ?string $notes = null, mixed $costCenter = null): array
    {
        $costCenter = $costCenter ? (int) $costCenter : null;

        return [
            ['account_id' => $debit, 'contra_account_id' => $credit, 'amount' => $amount, 'notes' => $notes, 'cost_center_id' => $costCenter],
            ['account_id' => $credit, 'contra_account_id' => $debit, 'amount' => -$amount, 'notes' => $notes, 'cost_center_id' => $costCenter],
        ];
    }

    /** المسلسل التالي ضمن النوع، بقفل حتى لا يتكرر بين جهازين. */
    public static function nextSerial(int $kind): int
    {
        $max = Journal::where('kind', $kind)->lockForUpdate()->max('serial_no');

        return ((int) $max) + 1;
    }

    /** يعيد بناء كل الأرصدة من أسطر القيود (يقابل RebCust). */
    public static function rebuildBalances(): int
    {
        $db = DB::connection(CompanyDatabase::CONNECTION);

        return $db->transaction(function () use ($db) {
            $db->table('accounts')->update(['balance' => 0]);

            return $db->update('UPDATE accounts a JOIN (SELECT account_id, SUM(amount_local) AS total FROM journal_lines GROUP BY account_id) t
                ON t.account_id = a.id SET a.balance = t.total');
        });
    }

    /**
     * مجاميع الشجرة: رصيد كل حساب رئيسي = مجموع أرصدة فروعه.
     *
     * @return array<int, float> رقم الحساب => الرصيد (للفرعي رصيده، وللرئيسي مجموع فروعه)
     */
    public static function treeBalances(): array
    {
        $accounts = Account::query()->get(['id', 'parent_id', 'balance', 'is_group']);
        $parents = $accounts->pluck('parent_id', 'id')->all();
        $totals = array_fill_keys(array_keys($parents), 0.0);

        foreach ($accounts as $account) {
            if ($account->is_group) {
                continue;
            }
            $amount = (float) $account->balance;
            $id = $account->id;
            $guard = 0;
            while ($id !== null && isset($totals[$id]) && $guard++ < 64) {
                $totals[$id] += $amount;
                $id = $parents[$id] ?? null;
            }
        }

        return $totals;
    }

    public static function treeBalance(int $accountId): float
    {
        $account = Account::find($accountId);
        if (! $account) {
            return 0.0;
        }
        if (! $account->is_group) {
            return (float) $account->balance;
        }

        return (float) Account::where('is_group', false)
            ->where('tree_code', 'like', $account->tree_code.'.%')
            ->sum('balance');
    }

    /** @return array<int, array<string, mixed>> */
    private static function prepare(Journal $journal, array $lines): array
    {
        $rows = [];
        $sum = 0.0;
        $currencyId = (int) ($journal->currency_id ?: Currency::local()->id);
        $rate = (float) ($journal->rate ?: 1);
        $journal->currency_id = $currencyId;
        $journal->rate = $rate;

        foreach ($lines as $line) {
            $amount = round((float) ($line['amount'] ?? 0), 4);
            if ($amount == 0.0) {
                continue;
            }
            $lineRate = (float) ($line['rate'] ?? 0) ?: $rate;
            $local = round($amount * $lineRate, 4);
            $sum += $local;
            $rows[] = [
                'account_id' => (int) $line['account_id'],
                'contra_account_id' => isset($line['contra_account_id']) ? ((int) $line['contra_account_id'] ?: null) : null,
                'amount' => $amount,
                'amount_local' => $local,
                'currency_id' => (int) ($line['currency_id'] ?? 0) ?: $currencyId,
                'rate' => $lineRate,
                'notes' => ($line['notes'] ?? null) ?: $journal->notes,
                'cost_center_id' => ($line['cost_center_id'] ?? null) ?: $journal->cost_center_id,
            ];
        }

        if (count($rows) < 2) {
            throw new InvalidArgumentException('القيد يحتاج سطرين على الأقل بمبالغ غير صفرية.');
        }
        if (abs($sum) > self::TOLERANCE) {
            throw new InvalidArgumentException('القيد غير متوازن: الفرق بين المدين والدائن '.Format::money(abs($sum), 2).'.');
        }

        self::assertAccounts(array_unique(array_column($rows, 'account_id')));

        return $rows;
    }

    /** الحسابات موجودة، وفرعية، وضمن درجة سرية المستخدم. */
    private static function assertAccounts(array $ids): void
    {
        $accounts = Account::whereIn('id', $ids)->get(['id', 'name', 'is_group', 'security_level'])->keyBy('id');
        $user = Auth::user();
        $level = $user && ! $user->is_system_admin ? (int) (UserSetting::find($user->id)?->security_level ?? 16) : 16;

        foreach ($ids as $id) {
            $account = $accounts->get($id);
            if (! $account) {
                throw new InvalidArgumentException("الحساب {$id} غير موجود.");
            }
            if ($account->is_group) {
                throw new InvalidArgumentException("الحساب {$id} {$account->name} حساب رئيسي، والقيود على الحسابات الفرعية فقط.");
            }
            if ((int) $account->security_level > $level) {
                throw new InvalidArgumentException("لا تملك صلاحية الحركة على الحساب {$id} {$account->name} (درجة السرية).");
            }
        }
    }

    /** التاريخ ضمن السنة المالية للقاعدة، وضمن فترة المستخدم إن كان مقيداً بها. */
    public static function assertDate(?string $date): void
    {
        if (! $date) {
            throw new InvalidArgumentException('تاريخ القيد مطلوب.');
        }
        if (app()->bound(CurrentCompany::class)) {
            $year = app(CurrentCompany::class)->fiscalYear();
            if ((int) substr($date, 0, 4) !== $year) {
                throw new InvalidArgumentException("التاريخ {$date} خارج السنة المالية {$year}.");
            }
        }

        $user = Auth::user();
        // السنة المغلقة بعد تدوير الميزانية: التعديل لمدير النظام فقط (ثم يعيد التدوير لتحديث أرصدة البداية)
        if ($user && ! $user->is_system_admin && app()->bound(CurrentCompany::class) && app(CurrentCompany::class)->year->is_closed) {
            throw new InvalidArgumentException('السنة المالية '.app(CurrentCompany::class)->fiscalYear().' مغلقة بعد تدوير الميزانية، والتعديل فيها لمدير النظام.');
        }
        if (! $user || $user->is_system_admin) {
            return;
        }
        $settings = UserSetting::find($user->id);
        if ($settings?->restrict_to_period
            && (($settings->period_from && $date < $settings->period_from->toDateString())
                || ($settings->period_to && $date > $settings->period_to->toDateString()))) {
            throw new InvalidArgumentException('التاريخ خارج الفترة المحاسبية المسموحة لك.');
        }
        // صلاحية التعديل للخلف: من لا يملكها لا يُدخل ولا يعدّل ولا يحذف حركة بتاريخ سابق لليوم
        if ($settings && ! $settings->allow_backdate && $date < now()->toDateString()) {
            throw new InvalidArgumentException('لا تملك صلاحية الإدخال أو التعديل بتاريخ سابق ('.$date.').');
        }
    }

    /** التقيد بحد الإئتمان الأعظمي: الحساب الذي زاد رصيده المدين فوق سقفه يمنع الحفظ. */
    private static function assertCreditLimits(array $touched): void
    {
        $user = Auth::user();
        if (! $user || $user->is_system_admin || ! UserSetting::find($user->id)?->enforce_credit_limit) {
            return;
        }
        $ids = array_keys(array_filter($touched, fn ($v) => $v > 0));
        foreach (Account::whereIn('id', $ids)->where('credit_limit', '>', 0)->get() as $account) {
            if ((float) $account->balance > (float) $account->credit_limit) {
                throw new InvalidArgumentException("تجاوز الحساب {$account->id} {$account->name} حد الإئتمان ("
                    .Format::money($account->credit_limit).').');
            }
        }
    }

    private static function removeLines(Journal $journal): void
    {
        foreach (JournalLine::where('journal_id', $journal->id)->get() as $line) {
            self::adjustBalance($line->account_id, -(float) $line->amount_local);
            $line->delete();
        }
    }

    /** الرصيد قيمة مشتقة: يُحدَّث مباشرة بلا نسخة في accounts_bak. */
    private static function adjustBalance(int $accountId, float $amount): void
    {
        Account::whereKey($accountId)->increment('balance', $amount);
    }
}
