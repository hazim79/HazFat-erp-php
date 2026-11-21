<?php

namespace App\Support\Printing;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Invoice;
use App\Models\Company\Journal;
use App\Models\Company\Store;
use App\Support\Format;
use App\Support\PrintSettings;
use App\Support\Tafqeet;

/**
 * الحقول التي يمكن وضعها على تصميم الطباعة لكل نوع مستند، وقيمها من المستند الفعلي.
 * أعمدة جدول البنود تُختار لكل جدول.
 */
final class TemplateFields
{
    public const FIELDS = [
        'invoice' => [
            'company_name' => 'اسم الشركة', 'header_lines' => 'أسطر الترويسة', 'doc_title' => 'عنوان الفاتورة', 'serial_no' => 'رقم الفاتورة',
            'date' => 'التاريخ', 'time' => 'الوقت', 'account_name' => 'اسم الزبون/المورد', 'account_id' => 'رقم الحساب',
            'account_phone' => 'هاتف الحساب', 'account_address' => 'عنوان الحساب', 'store' => 'المستودع', 'doc_no' => 'رقم الوثيقة',
            'pay_type' => 'طريقة الدفع', 'due_date' => 'الاستحقاق', 'total' => 'المجموع', 'discount' => 'الحسم', 'tax' => 'الضريبة',
            'net' => 'الصافي', 'paid' => 'المدفوع', 'remaining' => 'الباقي', 'words' => 'الصافي بالحروف', 'currency' => 'العملة',
            'balance' => 'رصيد الحساب', 'notes' => 'البيان', 'footer' => 'التذييل', 'user' => 'المستخدم', 'printed_at' => 'وقت الطباعة',
        ],
        'voucher' => [
            'company_name' => 'اسم الشركة', 'header_lines' => 'أسطر الترويسة', 'doc_title' => 'عنوان الإيصال', 'serial_no' => 'رقم الإيصال',
            'date' => 'التاريخ', 'person' => 'الدافع/المستلم', 'account_name' => 'اسم الحساب', 'account_id' => 'رقم الحساب',
            'cash_name' => 'الصندوق', 'amount' => 'المبلغ', 'words' => 'المبلغ بالحروف', 'currency' => 'العملة', 'cheque_no' => 'رقم الشيك',
            'notes' => 'وذلك عن (البيان)', 'balance' => 'رصيد الحساب', 'doc_no' => 'رقم الوثيقة', 'footer' => 'التذييل', 'user' => 'المستخدم',
            'printed_at' => 'وقت الطباعة',
        ],
    ];

    public const COLUMNS = [
        'line_no' => 'ت', 'item_id' => 'رقم المادة', 'item_code' => 'رمز المادة', 'item_name' => 'المادة', 'unit' => 'الوحدة',
        'qty' => 'الكمية', 'price' => 'السعر', 'discount' => 'الحسم', 'value' => 'القيمة', 'notes' => 'البيان',
    ];

    public const KINDS = ['field' => 'حقل', 'text' => 'نص ثابت', 'line' => 'خط', 'box' => 'إطار', 'table' => 'جدول البنود'];

    /** قيم الحقول من فاتورة. @return array{0: array<string,string>, 1: list<array<string,string>>} */
    public static function forInvoice(Invoice $invoice): array
    {
        $s = PrintSettings::get();
        $currency = Currency::find($invoice->currency_id);
        $d = (int) ($currency?->decimals ?? 0);
        $m = fn ($v) => Format::money($v, $d);
        $account = $invoice->account_id ? Account::find($invoice->account_id) : null;
        $posted = in_array($invoice->kind, Invoice::POSTED, true);

        $values = [
            'company_name' => $s['company_name'], 'header_lines' => $s['header_lines'], 'footer' => $s['footer'],
            'doc_title' => 'فاتورة '.Invoice::kindName($invoice->kind).($posted ? ($invoice->pay_type ? ' آجلة' : ' نقدية') : ''),
            'serial_no' => (string) $invoice->serial_no, 'date' => $invoice->date->toDateString(),
            'time' => $invoice->time ? substr($invoice->time, 0, 5) : '', 'account_name' => $account?->name ?? '',
            'account_id' => (string) ($account?->id ?? ''), 'account_phone' => $account?->mobile ?: ($account?->phone ?? ''),
            'account_address' => $account?->address ?? '', 'store' => Store::whereKey($invoice->store_id)->value('name') ?? '',
            'doc_no' => (string) $invoice->doc_no, 'pay_type' => $invoice->pay_type ? 'آجل' : 'نقدي',
            'due_date' => $invoice->due_date?->toDateString() ?? '', 'total' => $m($invoice->total),
            'discount' => (float) $invoice->discount_amount ? $m(abs($invoice->discount_amount)) : '',
            'tax' => (float) $invoice->tax_amount ? $m($invoice->tax_amount) : '', 'net' => $m($invoice->net),
            'paid' => $m($invoice->paid_amount), 'remaining' => $m((float) $invoice->net - (float) $invoice->paid_amount),
            'words' => Tafqeet::words($invoice->net, $currency), 'currency' => $currency?->name ?? '',
            'balance' => $account ? Format::money(abs((float) $account->balance), $d).((float) $account->balance >= 0 ? ' مدين' : ' دائن') : '',
            'notes' => (string) $invoice->notes, 'user' => auth()->user()?->name ?? '', 'printed_at' => now()->format('Y-m-d H:i'),
        ];

        $rows = [];
        foreach ($invoice->lines()->whereNull('parent_line_id')->with('item.units')->get() as $i => $l) {
            $rows[] = [
                'line_no' => (string) ($i + 1), 'item_id' => (string) $l->item_id, 'item_code' => (string) $l->item?->code,
                'item_name' => (string) $l->item?->name, 'unit' => (string) $l->item?->units->firstWhere('unit_no', $l->unit_no)?->name,
                'qty' => \App\Reports\Cell::qty((float) $l->qty), 'price' => $m($l->price),
                'discount' => (float) $l->line_discount ? $m($l->line_discount) : '', 'value' => $m($l->value), 'notes' => (string) $l->notes,
            ];
        }

        return [$values, $rows];
    }

    /** قيم الحقول من إيصال قبض أو دفع. @return array<string,string> */
    public static function forVoucher(Journal $journal): array
    {
        $s = PrintSettings::get();
        $currency = Currency::find($journal->currency_id);
        $d = (int) ($currency?->decimals ?? 0);
        $account = $journal->account_id ? Account::find($journal->account_id) : null;

        return [
            'company_name' => $s['company_name'], 'header_lines' => $s['header_lines'], 'footer' => $s['footer'],
            'doc_title' => $journal->kind === Journal::RECEIPT ? 'إيصال قبض' : 'إيصال دفع', 'serial_no' => (string) $journal->serial_no,
            'date' => $journal->date->toDateString(), 'person' => (string) ($journal->person_name ?: $account?->name),
            'account_name' => $account?->name ?? '', 'account_id' => (string) ($account?->id ?? ''),
            'cash_name' => (string) Account::whereKey($journal->cash_account_id)->value('name'),
            'amount' => Format::money($journal->amount, $d), 'words' => Tafqeet::words($journal->amount, $currency),
            'currency' => $currency?->name ?? '', 'cheque_no' => (string) $journal->cheque_no, 'notes' => (string) $journal->notes,
            'balance' => $account ? Format::money(abs((float) $account->balance), $d).((float) $account->balance >= 0 ? ' مدين' : ' دائن') : '',
            'doc_no' => (string) $journal->doc_no, 'user' => auth()->user()?->name ?? '', 'printed_at' => now()->format('Y-m-d H:i'),
        ];
    }

    /** قيم تجريبية تظهر في المصمم: اسم الحقل بين قوسين. */
    public static function samples(string $docType): array
    {
        return array_map(fn ($label) => '«'.$label.'»', self::FIELDS[$docType] ?? []);
    }
}
