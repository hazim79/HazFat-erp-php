<?php

namespace App\Livewire\Settings;

use App\Models\Company\Setting;
use App\Support\PrintSettings;
use Livewire\Attributes\Title;
use Livewire\Component;

/** تصميم طباعة الفواتير والإيصالات ولصاقات الباركود. */
#[Title('تصميم طباعة الفواتير')]
class PrintDesign extends Component
{
    public array $form = [];

    public ?string $message = null;

    public function mount(): void
    {
        $this->form = PrintSettings::get();
    }

    public function save(): void
    {
        $data = $this->validate([
            'form.company_name' => 'nullable|string|max:150',
            'form.header_lines' => 'nullable|string|max:1000',
            'form.footer' => 'nullable|string|max:255',
            'form.invoice_paper' => 'required|in:'.implode(',', array_keys(PrintSettings::PAPERS)),
            'form.voucher_paper' => 'required|in:'.implode(',', array_keys(PrintSettings::PAPERS)),
            'form.show_words' => 'boolean',
            'form.voucher_copies' => 'required|integer|in:1,2',
            'form.show_balance' => 'boolean',
            'form.signatures' => 'nullable|string|max:255',
            'form.label_width' => 'required|numeric|min:20|max:120',
            'form.label_height' => 'required|numeric|min:10|max:100',
            'form.label_columns' => 'required|integer|min:1|max:10',
            'form.label_price_level' => 'required|integer|min:1|max:5',
            'form.label_show_name' => 'boolean',
            'form.label_show_price' => 'boolean',
            'form.label_show_company' => 'boolean',
        ], [], ['form.label_width' => 'عرض اللصاقة', 'form.label_height' => 'ارتفاع اللصاقة'])['form'];
        Setting::put('print', $data);
        $this->message = 'تم حفظ إعدادات الطباعة.';
    }

    public function render()
    {
        return view('livewire.settings.print-design', [
            'papers' => PrintSettings::PAPERS,
            'priceNames' => Setting::get('price_names', []),
        ]);
    }
}
