<?php

namespace App\Reports;

use App\Livewire\Entries\JournalScreen;
use App\Support\CurrentCompany;

/**
 * أساس التقارير: كل تقرير يعرّف شروطه (filters) ويعيد جداول (أعمدة، أسطر، مجاميع)
 * تعرضها شاشة التقارير الموحّدة مع الطباعة والتصدير إلى Excel والانتقال إلى المستند.
 *
 * أنواع الشروط: date, account, leaf_account, item, store, category, cost_center, select, check, text, number, recipe.
 * أنواع الأعمدة: text, money, qty, number, percent, date.
 * مفاتيح خاصة في السطر: _link (رابط المستند)، _level (مستوى الإزاحة في الشجرة)، _class (total / group / muted).
 */
abstract class Report
{
    abstract public function title(): string;

    abstract public function permission(): string;

    /** @return array<string, array{type:string, label:string, default?:mixed, options?:array}> */
    public function filters(): array
    {
        return [];
    }

    /** @return array{summary: list<array{0:string,1:string}>, tables: list<array<string,mixed>>} */
    abstract public function run(array $f): array;

    /** فترة السنة المالية الافتراضية. */
    protected function period(): array
    {
        $year = app()->bound(CurrentCompany::class) ? app(CurrentCompany::class)->fiscalYear() : (int) date('Y');

        return [
            'from' => ['type' => 'date', 'label' => 'من تاريخ', 'default' => "{$year}-01-01"],
            'to' => ['type' => 'date', 'label' => 'إلى تاريخ', 'default' => JournalScreen::defaultDate()],
        ];
    }

    protected static function table(array $columns, array $rows, ?array $totals = null, ?string $title = null): array
    {
        return compact('columns', 'rows', 'totals', 'title');
    }

    protected static function result(array $tables, array $summary = []): array
    {
        return ['summary' => $summary, 'tables' => $tables];
    }

    /** حدّا التاريخ. */
    protected static function dates(array $f): array
    {
        return [$f['from'] ?? '1900-01-01', $f['to'] ?? '9999-12-31'];
    }
}
