<?php

namespace App\Http\Controllers;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Invoice;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\Journal;
use App\Models\Company\PrintTemplate;
use App\Support\Printing\TemplateFields;
use App\Models\Company\Setting;
use App\Support\PrintSettings;
use App\Support\Tafqeet;
use Illuminate\Http\Request;

/** صفحات الطباعة: الفاتورة، والإيصال، والقيد، ولصاقات الباركود (تُطبع من المتصفح على ورق A4 أو A5 أو 80 ملم). */
class PrintController
{
    private const ENTRY_PERMISSIONS = [
        1 => 'entry.simple', 2 => 'entry.complex', 3 => 'entry.cash_day', 4 => 'entry.pro_day', 5 => 'entry.receipt',
        6 => 'entry.payment', 7 => 'entry.order_receipt', 8 => 'entry.order_payment', 9 => 'entry.order_spend',
        10 => 'entry.opening', 11 => 'entry.papers', 12 => 'entry.papers.pay',
    ];

    public function invoice(Request $request, int $id)
    {
        $invoice = Invoice::with(['type', 'account'])->findOrFail($id);
        $user = $request->user();
        abort_unless($user->hasPermission($invoice->type->permissionKey()) || $user->hasPermission('report.invoices'), 403);

        if ($template = $this->templateFor($request, 'invoice', $invoice->invoice_type_id)) {
            [$values, $rows] = TemplateFields::forInvoice($invoice);

            return view('print.designed', compact('template', 'values', 'rows'));
        }

        $lines = $invoice->lines()->whereNull('parent_line_id')->with(['item.units'])->get();
        $currency = Currency::find($invoice->currency_id);
        $settings = PrintSettings::get();

        return view('print.invoice', [
            'invoice' => $invoice, 'lines' => $lines, 'currency' => $currency, 's' => $settings,
            'paper' => $request->query('paper', $settings['invoice_paper']),
            'store' => \App\Models\Company\Store::find($invoice->store_id),
            'words' => $settings['show_words'] ? Tafqeet::words($invoice->net, $currency) : null,
            'balance' => $settings['show_balance'] && $invoice->account_id ? (float) Account::whereKey($invoice->account_id)->value('balance') : null,
        ]);
    }

    public function journal(Request $request, int $id)
    {
        $journal = Journal::with(['lines.account', 'account', 'cashAccount'])->findOrFail($id);
        abort_unless($request->user()->hasPermission(self::ENTRY_PERMISSIONS[$journal->kind] ?? 'report.daily'), 403);
        $currency = Currency::find($journal->currency_id);
        $settings = PrintSettings::get();
        $voucher = in_array($journal->kind, [Journal::RECEIPT, Journal::PAYMENT], true);
        if ($voucher && ($template = $this->templateFor($request, 'voucher'))) {
            return view('print.designed', ['template' => $template, 'values' => TemplateFields::forVoucher($journal), 'rows' => [],
                'copies' => (int) $settings['voucher_copies']]);
        }

        return view($voucher ? 'print.voucher' : 'print.journal', [
            'journal' => $journal, 'currency' => $currency, 's' => $settings,
            'paper' => $request->query('paper', $voucher ? $settings['voucher_paper'] : 'A4'),
            'copies' => $voucher ? (int) $settings['voucher_copies'] : 1,
            'words' => $settings['show_words'] ? Tafqeet::words($journal->amount, $currency) : null,
            'balance' => $settings['show_balance'] && $journal->account_id ? (float) Account::whereKey($journal->account_id)->value('balance') : null,
        ]);
    }

    /** التصميم المطلوب (?template=رقم)، أو الفعّال، إلا مع ?layout=default. */
    private function templateFor(Request $request, string $docType, ?int $invoiceTypeId = null): ?PrintTemplate
    {
        if ($request->query('layout') === 'default') {
            return null;
        }
        if ($request->filled('template')) {
            return PrintTemplate::where('doc_type', $docType)->find((int) $request->query('template'));
        }

        return PrintTemplate::activeFor($docType, $invoiceTypeId);
    }

    /** معاينة تصميم من المصمم بآخر مستند من نوعه. */
    public function previewTemplate(Request $request, int $id)
    {
        abort_unless($request->user()->hasPermission('settings.print'), 403);
        $template = PrintTemplate::findOrFail($id);
        if ($template->doc_type === 'voucher') {
            $journal = Journal::whereIn('kind', [Journal::RECEIPT, Journal::PAYMENT])->latest('id')->first();
            abort_unless($journal, 404, 'لا يوجد إيصال للمعاينة بعد.');
            $values = TemplateFields::forVoucher($journal);
            $rows = [];
        } else {
            $invoice = Invoice::query()->when($template->invoice_type_id, fn ($q, $t) => $q->where('invoice_type_id', $t))->latest('id')->first();
            abort_unless($invoice, 404, 'لا توجد فاتورة للمعاينة بعد.');
            [$values, $rows] = TemplateFields::forInvoice($invoice);
        }
        $request->query->set('preview', '1');

        return view('print.designed', compact('template', 'values', 'rows'));
    }

    /** لصاقات الباركود: items=رقم:وحدة:عدد,... */
    public function labels(Request $request)
    {
        abort_unless($request->user()->hasPermission('tools.barcode'), 403);
        $settings = PrintSettings::get();
        $labels = [];
        foreach (explode(',', (string) $request->query('items', '')) as $spec) {
            [$itemId, $unitNo, $copies] = array_map('intval', array_pad(explode(':', $spec), 3, 1)) + [1, 1, 1];
            $item = Item::with(['units', 'prices'])->find($itemId);
            if (! $item) {
                continue;
            }
            $unitNo = max(1, $unitNo);
            $code = ItemBarcode::where('item_id', $item->id)->where('unit_no', $unitNo)->value('barcode') ?? (string) $item->id;
            for ($i = 0; $i < min(500, max(1, $copies)); $i++) {
                $labels[] = ['code' => $code, 'name' => $item->name, 'unit' => $item->units->firstWhere('unit_no', $unitNo)?->name,
                    'price' => $item->price($unitNo, (int) $settings['label_price_level'])];
            }
        }

        return view('print.labels', ['labels' => $labels, 's' => $settings]);
    }
}
