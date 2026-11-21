<?php

namespace App\Livewire\Reports;

use App\Models\Company\Account;
use App\Models\Company\CostCenter;
use App\Models\Company\Item;
use App\Models\Company\ItemCategory;
use App\Models\Company\Recipe;
use App\Models\Company\Store;
use App\Reports\Registry;
use App\Reports\Report;
use Livewire\Component;

/**
 * شاشة التقارير الموحّدة: الشروط في الأعلى، و F5 (عرض) يُظهر النتائج، و F3 للطباعة،
 * وزر Excel للتصدير، وكل سطر مرتبط بمستنده ينتقل إليه.
 */
class ReportScreen extends Component
{
    public string $key = '';

    public array $filters = [];

    public bool $ran = false;

    public ?string $error = null;

    public function mount(string $key): void
    {
        $report = $this->report($key);
        $this->key = $key;
        foreach ($report->filters() as $name => $def) {
            $this->filters[$name] = $def['default'] ?? ($def['type'] === 'check' ? false : '');
        }
        // الشروط من الرابط (الانتقال من تقرير آخر) تُعرض مباشرة
        $query = array_intersect_key(request()->query(), $this->filters);
        if ($query) {
            foreach ($query as $k => $v) {
                $this->filters[$k] = $v;
            }
            $this->ran = true;
        }
    }

    private function report(?string $key = null): Report
    {
        $report = Registry::make($key ?? $this->key);
        abort_unless(auth()->user()->hasPermission($report->permission()), 403, 'لا تملك صلاحية هذا التقرير.');

        return $report;
    }

    public function show(): void
    {
        $this->ran = true;
    }

    public function exportUrl(): string
    {
        return route('reports.export', ['key' => $this->key] + array_filter($this->filters, fn ($v) => $v !== '' && $v !== null && $v !== false));
    }

    public function render()
    {
        $report = $this->report();
        $result = null;
        $this->error = null;
        if ($this->ran) {
            try {
                $result = $report->run($this->filters);
            } catch (\InvalidArgumentException $e) {
                $this->error = $e->getMessage();
            }
        }
        $types = array_column($report->filters(), 'type');

        return view('livewire.reports.report', [
            'report' => $report,
            'result' => $result,
            'accountNames' => array_intersect($types, ['account', 'leaf_account'])
                ? Account::orderBy('tree_code')->pluck('name', 'id') : collect(),
            'itemNames' => in_array('item', $types, true) ? Item::orderBy('id')->pluck('name', 'id') : collect(),
            'stores' => Store::orderBy('id')->pluck('name', 'id'),
            'categories' => in_array('category', $types, true) ? ItemCategory::orderBy('tree_code')->pluck('name', 'id') : collect(),
            'costCenters' => in_array('cost_center', $types, true) ? CostCenter::orderBy('id')->pluck('name', 'id') : collect(),
            'recipes' => in_array('recipe', $types, true) ? Recipe::orderBy('id')->pluck('name', 'id') : collect(),
        ])->title($report->title());
    }
}
