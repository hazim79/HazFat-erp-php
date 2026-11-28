<?php

namespace App\Livewire\Tools;

use App\Models\Company\Invoice;
use App\Models\Company\Item;
use App\Models\Company\ItemUnit;
use Livewire\Attributes\Title;
use Livewire\Component;

/** تصميم وطباعة الباركود: اختيار المواد وعدد اللصاقات (أو جلبها من فاتورة شراء)، ثم الطباعة. */
#[Title('تصميم وطباعة الباركود')]
class BarcodeLabels extends Component
{
    public array $rows = [];

    public string $invoiceSerial = '';

    public ?string $error = null;

    public function mount(): void
    {
        $this->rows = [['item' => '', 'unit_no' => 1, 'copies' => 1]];
    }

    public function addRow(): void
    {
        $this->rows[] = ['item' => '', 'unit_no' => 1, 'copies' => 1];
    }

    public function removeRow(int $i): void
    {
        array_splice($this->rows, $i, 1);
    }

    /** يجلب مواد فاتورة شراء بكمياتها (لصاقة لكل قطعة). */
    public function loadInvoice(): void
    {
        $this->error = null;
        $invoice = Invoice::where('kind', Invoice::PURCHASE)->where('serial_no', (int) $this->invoiceSerial)->orderByDesc('id')->first();
        if (! $invoice) {
            $this->error = 'لا توجد فاتورة شراء بهذا الرقم.';

            return;
        }
        $this->rows = $invoice->lines()->whereNull('parent_line_id')->get()->map(fn ($l) => [
            'item' => (string) $l->item_id, 'unit_no' => $l->unit_no, 'copies' => (int) ceil((float) $l->qty),
        ])->all();
    }

    public function printUrl(): string
    {
        $items = collect($this->rows)->filter(fn ($r) => (int) $r['item'] > 0)
            ->map(fn ($r) => (int) $r['item'].':'.(int) ($r['unit_no'] ?: 1).':'.max(1, (int) $r['copies']))->implode(',');

        return route('print.labels', ['items' => $items]);
    }

    public function render()
    {
        $ids = array_filter(array_map(fn ($r) => (int) $r['item'], $this->rows));

        return view('livewire.tools.barcode-labels', [
            'itemNames' => Item::orderBy('id')->pluck('name', 'id'),
            'units' => ItemUnit::whereIn('item_id', $ids)->orderBy('unit_no')->get()->groupBy('item_id'),
            'total' => array_sum(array_map(fn ($r) => (int) $r['item'] > 0 ? max(1, (int) $r['copies']) : 0, $this->rows)),
        ]);
    }
}
