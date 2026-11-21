<?php

namespace App\Livewire\Settings;

use App\Livewire\Cards\CardComponent;
use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\Currency;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceBook;
use App\Models\Company\InvoiceType;
use App\Models\Company\Permission;
use App\Models\Company\Setting;
use App\Models\Company\Store;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/**
 * تصميم إعدادات الفواتير (ConfigBill): كل تصميم شاشة فواتير مستقلة بأنواعها وحساباتها
 * وقيمها الافتراضية وخيارات السلوك، ولها بند في القائمة وصلاحية خاصة.
 */
#[Title('تصميم اعدادات الفواتير')]
class InvoiceTypes extends CardComponent
{
    public const ACCOUNT_FIELDS = [
        'default_account_id' => 'الحساب الافتراضي', 'cash_account_id' => 'حساب الصندوق',
        'sales_account_id' => 'حساب المبيعات', 'sales_return_account_id' => 'حساب مردود المبيعات',
        'purchase_account_id' => 'حساب المشتريات', 'purchase_return_account_id' => 'حساب مردود المشتريات',
        'sales_discount_account_id' => 'حساب حسم المبيعات', 'purchase_discount_account_id' => 'حساب حسم المشتريات',
        'tax_account_id' => 'حساب الضريبة',
    ];

    public const TAX_MODES = ['none' => 'بلا ضريبة', 'item' => 'على المادة', 'invoice' => 'على الفاتورة', 'both' => 'على المادة والفاتورة'];

    protected function model(): string
    {
        return InvoiceType::class;
    }

    protected function orderColumn(): string
    {
        return 'menu_order';
    }

    protected function defaults(): array
    {
        $next = ((int) InvoiceType::max('id')) + 1;

        return array_fill_keys(array_keys(self::ACCOUNT_FIELDS), null) + [
            'id' => $next, 'name' => '', 'menu_order' => $next, 'shortcut' => null, 'allowed_kinds' => [0],
            'default_kind' => 0, 'tax_mode' => Setting::get('tax_mode', 'none'), 'options' => ['instant_stock', 'instant_balances'],
            'default_store_id' => 1, 'default_currency_id' => 1, 'default_book_id' => 1, 'default_pay_type' => 0,
            'default_price_level' => 1, 'default_quantity' => 1, 'min_profit_percent' => 0, 'max_profit_percent' => 0,
        ];
    }

    protected function toForm(CompanyModel $record): array
    {
        $data = parent::toForm($record);
        $data['allowed_kinds'] = array_map('intval', $record->allowed_kinds ?? []);
        $data['options'] = $record->options ?? [];
        foreach (['default_quantity', 'min_profit_percent', 'max_profit_percent'] as $k) {
            $data[$k] = (float) $record->{$k};
        }

        return $data;
    }

    protected function rules(): array
    {
        $accounts = collect(self::ACCOUNT_FIELDS)->mapWithKeys(fn ($v, $k) => ['form.'.$k => 'nullable|integer|exists:company.accounts,id'])->all();

        return $accounts + [
            'form.id' => ['required', 'integer', 'min:1', 'max:999', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.invoice_types', 'id')],
            'form.name' => 'required|string|max:100',
            'form.menu_order' => 'required|integer|min:0',
            'form.shortcut' => 'nullable|string|max:20',
            'form.allowed_kinds' => 'required|array|min:1',
            'form.allowed_kinds.*' => 'integer|in:'.implode(',', array_keys(InvoiceType::KINDS)),
            'form.default_kind' => 'required|integer|in:'.implode(',', array_map('intval', (array) ($this->form['allowed_kinds'] ?? []))),
            'form.tax_mode' => 'required|in:none,item,invoice,both',
            'form.options' => 'array',
            'form.options.*' => 'string|in:'.implode(',', array_keys(config('hazfat_invoice_options'))),
            'form.default_store_id' => 'nullable|integer|exists:company.stores,id',
            'form.default_currency_id' => 'nullable|integer|exists:company.currencies,id',
            'form.default_book_id' => 'nullable|integer|exists:company.invoice_books,id',
            'form.default_pay_type' => 'required|integer|in:0,1',
            'form.default_price_level' => 'nullable|integer|min:1|max:5',
            'form.default_quantity' => 'nullable|numeric|min:0',
            'form.min_profit_percent' => 'nullable|numeric|min:0',
            'form.max_profit_percent' => 'nullable|numeric|min:0',
        ];
    }

    protected function attributes(): array
    {
        return collect(self::ACCOUNT_FIELDS)->mapWithKeys(fn ($v, $k) => ['form.'.$k => $v])->all()
            + ['form.name' => 'اسم التصميم', 'form.allowed_kinds' => 'أنواع الفواتير', 'form.default_kind' => 'النوع الافتراضي'];
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            unset($data['id']);
        }
        $data['allowed_kinds'] = array_values(array_map('intval', $data['allowed_kinds']));
        $data['options'] = array_values($data['options'] ?? []);
        foreach (['default_quantity', 'min_profit_percent', 'max_profit_percent'] as $k) {
            $data[$k] = (float) ($data[$k] ?? 0);
        }
        $record->fill($data)->save();
        Permission::syncFromConfig();
    }

    public function delete(): void
    {
        if ($this->recordId && Invoice::where('invoice_type_id', $this->recordId)->exists()) {
            $this->error = 'لا يُحذف تصميم عليه فواتير.';

            return;
        }
        if (InvoiceType::count() === 1) {
            $this->error = 'لا بد من تصميم واحد على الأقل.';

            return;
        }
        parent::delete();
    }

    protected function destroy(CompanyModel $record): void
    {
        Permission::where('key', 'invoice.design.'.$record->getKey())->delete();
        $record->delete();
    }

    public function render()
    {
        return view('livewire.settings.invoice-types', [
            'designs' => InvoiceType::orderBy('menu_order')->get(['id', 'name']),
            'kinds' => InvoiceType::KINDS,
            'options' => config('hazfat_invoice_options'),
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'stores' => Store::orderBy('id')->get(['id', 'name']),
            'currencies' => Currency::orderBy('id')->get(['id', 'name']),
            'books' => InvoiceBook::orderBy('id')->get(['id', 'name']),
            'priceNames' => Setting::get('price_names', []),
        ]);
    }
}
