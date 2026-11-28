<?php

namespace App\Support\Tools;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Item;
use App\Models\Company\ItemCategory;
use App\Models\Company\Setting;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\Inventory\CostEngine;
use App\Support\ItemPricing;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * الخدمات المتفرقة (Service في النظام المرجعي):
 * نقل حركة حساب إلى حساب آخر، ونقل حركة مادة إلى مادة أخرى، والتسعير الجماعي للمواد.
 */
final class Services
{
    public const PRICE_MODES = [
        'keep' => 'بلا تغيير', 'percent' => 'زيادة/تخفيض بنسبة % من السعر الحالي', 'add' => 'زيادة/تخفيض بمبلغ ثابت',
        'avg_cost' => 'نسبة % فوق وسطي الكلفة', 'last_cost' => 'نسبة % فوق آخر شراء', 'max_cost' => 'نسبة % فوق أعلى شراء',
        'regular' => 'نسبة % من السعر النظامي',
    ];

    /**
     * ينقل حركة حساب (أسطر القيود وحقول الفواتير والسندات والأوراق) إلى حساب آخر خلال فترة، ثم يعيد بناء الأرصدة.
     *
     * @return int عدد أسطر القيود المنقولة
     */
    public static function moveAccount(int $from, int $to, ?string $fromDate = null, ?string $toDate = null): int
    {
        if ($from === $to) {
            throw new InvalidArgumentException('اختر حساباً آخر للنقل إليه.');
        }
        foreach ([$from => 'الحساب المنقول منه', $to => 'الحساب المنقول إليه'] as $id => $label) {
            $a = Account::find($id);
            if (! $a || $a->is_group) {
                throw new InvalidArgumentException("{$label}: اختر حساباً فرعياً موجوداً.");
            }
        }
        self::guardDates($fromDate, $toDate);

        return DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($from, $to, $fromDate, $toDate) {
            $db = DB::connection(CompanyDatabase::CONNECTION);
            $range = fn ($q, string $col = 'date') => $q->when($fromDate, fn ($q) => $q->where($col, '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->where($col, '<=', $toDate));
            $journals = $range($db->table('journals'))->select('id');
            $invoices = $range($db->table('invoices'))->select('id');
            $papers = $range($db->table('papers'))->select('id');

            $n = $db->table('journal_lines')->whereIn('journal_id', $journals)->where('account_id', $from)->update(['account_id' => $to]);
            $db->table('journal_lines')->whereIn('journal_id', $journals)->where('contra_account_id', $from)->update(['contra_account_id' => $to]);
            foreach (['account_id', 'cash_account_id'] as $col) {
                $range($db->table('journals'))->where($col, $from)->update([$col => $to]);
            }
            foreach (['account_id', 'cash_account_id', 'discount_account_id', 'tax_account_id', 'expense_debit_account_id',
                'expense_credit_account_id', 'salesman_account_id'] as $col) {
                $range($db->table('invoices'))->where($col, $from)->update([$col => $to]);
            }
            $db->table('invoice_payments')->whereIn('invoice_id', $invoices)->where('account_id', $from)->update(['account_id' => $to]);
            foreach (['account_id', 'papers_account_id'] as $col) {
                $range($db->table('papers'))->where($col, $from)->update([$col => $to]);
            }
            foreach (['settle_cash_account_id', 'commission_account_id'] as $col) {
                $db->table('paper_lines')->whereIn('paper_id', $papers)->where($col, $from)->update([$col => $to]);
            }
            Ledger::rebuildBalances();

            return $n;
        });
    }

    /**
     * ينقل حركة مادة (أسطر الفواتير) إلى مادة أخرى خلال فترة، ثم يعيد احتساب الكلفة والأرصدة للمادتين.
     * إن لم تكن للمادة الجديدة الوحدة نفسها بالعامل نفسه، يُحوَّل السطر إلى الوحدة الأساسية.
     *
     * @return int عدد الأسطر المنقولة
     */
    public static function moveItem(int $from, int $to, ?string $fromDate = null, ?string $toDate = null): int
    {
        if ($from === $to) {
            throw new InvalidArgumentException('اختر مادة أخرى للنقل إليها.');
        }
        $source = Item::with(['units', 'type'])->find($from);
        $target = Item::with(['units', 'type'])->find($to);
        if (! $source || ! $target) {
            throw new InvalidArgumentException('المادة غير موجودة.');
        }
        if (($source->type?->tracksStock() ?? true) !== ($target->type?->tracksStock() ?? true)) {
            throw new InvalidArgumentException('لا تُنقل حركة مادة مخزنية إلى مادة خدمية أو العكس.');
        }
        if (! $target->units->firstWhere('unit_no', 1)) {
            throw new InvalidArgumentException("عرّف الوحدة الأساسية للمادة {$target->name}.");
        }
        self::guardDates($fromDate, $toDate);

        return DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($source, $target, $fromDate, $toDate) {
            $db = DB::connection(CompanyDatabase::CONNECTION);
            $lines = $db->table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')
                ->where('l.item_id', $source->id)
                ->when($fromDate, fn ($q) => $q->where('i.date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->where('i.date', '<=', $toDate));
            $min = (clone $lines)->min('i.date');
            $rows = (clone $lines)->get(['l.id', 'l.unit_no', 'l.factor']);

            foreach ($rows as $r) {
                $unit = $target->units->firstWhere('unit_no', (int) $r->unit_no);
                if ($unit && abs((float) $unit->factor - (float) $r->factor) < 0.000001) {
                    $db->table('invoice_lines')->where('id', $r->id)->update(['item_id' => $target->id]);
                } else {
                    // MySQL يحدّث الأعمدة بالترتيب، فيُحسب السعر بالعامل القديم قبل تغييره
                    $db->table('invoice_lines')->where('id', $r->id)->update([
                        'price' => DB::raw('IF(factor = 0, price, price / factor)'), 'qty' => DB::raw('qty_base'),
                        'item_id' => $target->id, 'unit_no' => 1, 'factor' => 1,
                    ]);
                }
            }
            if ($min) {
                CostEngine::recalc($min, [$source->id, $target->id]);
            }

            return $rows->count();
        });
    }

    /**
     * أسعار مقترحة للتسعير الجماعي (تُعرض للمستخدم قبل الاعتماد).
     *
     * @param  array{category_id?:int|null, item_type_id?:int|null}  $filter
     * @param  array<int, array{mode:string, value:float|string|null}>  $rules  مستوى السعر 1..5 => القاعدة
     * @return list<array<string, mixed>> بالشكل الذي تعتمده PriceProposals::apply
     */
    public static function repricing(array $filter, array $rules): array
    {
        $rules = array_filter($rules, fn ($r) => ($r['mode'] ?? 'keep') !== 'keep' && isset(self::PRICE_MODES[$r['mode']]));
        if (! $rules) {
            throw new InvalidArgumentException('اختر طريقة التسعير لسعر واحد على الأقل.');
        }
        $names = Setting::get('price_names', []);
        $decimals = (int) (Currency::where('is_local', true)->value('decimals') ?? 0);
        $query = Item::with(['units', 'prices'])->where('is_active', true)->orderBy('id');
        if (! empty($filter['category_id']) && ($cat = ItemCategory::find((int) $filter['category_id']))) {
            $ids = ItemCategory::where('id', $cat->id)->orWhere('tree_code', 'like', $cat->tree_code.'.%')->pluck('id');
            $query->whereIn('category_id', $ids);
        }
        if (! empty($filter['item_type_id'])) {
            $query->where('item_type_id', (int) $filter['item_type_id']);
        }

        $out = [];
        foreach ($query->get() as $item) {
            foreach ($item->units as $unit) {
                foreach ($rules as $level => $rule) {
                    $level = (int) $level;
                    $v = (float) ($rule['value'] ?? 0);
                    $current = $item->price($unit->unit_no, $level);
                    $new = match ($rule['mode']) {
                        'percent' => $current * (1 + $v / 100),
                        'add' => $current > 0 ? $current + $v * (float) $unit->factor : null,
                        default => ItemPricing::base($item, $rule['mode']) * (1 + $v / 100) * (float) $unit->factor,
                    };
                    if ($new === null || $new <= 0) {
                        continue;
                    }
                    $new = ItemPricing::round($new, (float) $item->rounding);
                    if ((float) $item->rounding <= 0) {
                        $new = round($new, $decimals);
                    }
                    if (abs($new - $current) < 0.00005) {
                        continue;
                    }
                    $out[] = [
                        'key' => "{$item->id}-{$unit->unit_no}-{$level}", 'item_id' => $item->id, 'item_name' => $item->name,
                        'unit_no' => $unit->unit_no, 'unit_name' => $unit->name, 'level' => $level,
                        'level_name' => $names[$level - 1] ?? 'السعر '.$level, 'old_price' => $current, 'new_price' => $new,
                    ];
                }
            }
        }

        return $out;
    }

    private static function guardDates(?string $fromDate, ?string $toDate): void
    {
        if ($fromDate && $toDate && $fromDate > $toDate) {
            throw new InvalidArgumentException('تاريخ البداية بعد تاريخ النهاية.');
        }
        Ledger::assertDate($fromDate ?: ($toDate ?: \App\Livewire\Entries\JournalScreen::defaultDate()));
    }
}
