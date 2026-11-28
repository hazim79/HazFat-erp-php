<?php

namespace App\Livewire\Cards;

use App\Models\Company\Account;
use App\Models\Company\Area;
use App\Models\Company\CompanyModel;
use App\Models\Company\CostCenter;
use App\Models\Company\Currency;
use App\Models\Company\InvoiceBook;
use App\Models\Company\Setting;
use App\Models\Company\Store;
use App\Support\Accounting\Ledger;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** بطاقة حساب (CustCard في المرجع). */
#[Title('فتح وتعديل بطاقة حساب')]
class AccountCard extends CardComponent
{
    public string $tab = 'specs';

    protected function model(): string
    {
        return Account::class;
    }

    protected function orderColumn(): string
    {
        return 'tree_code';
    }

    protected function searchColumns(): array
    {
        return ['name', 'code', 'phone', 'mobile'];
    }

    protected function defaults(): array
    {
        return [
            'id' => null, 'parent_id' => null, 'name' => '', 'code' => null, 'is_group' => false,
            'final_account' => 3, 'currency_id' => Currency::where('is_local', true)->value('id') ?? 1,
            'security_level' => 0, 'default_price_level' => null, 'special_discount' => 0,
            'credit_limit' => 0, 'credit_days' => 0, 'pay_ratio' => 0, 'title' => 0,
            'address' => null, 'phone' => null, 'mobile' => null, 'email' => null, 'national_id' => null,
            'tax_number' => null, 'commercial_register' => null, 'tag1' => null, 'tag2' => null, 'tag3' => null,
            'tag4' => null, 'area_id' => null, 'street' => null, 'route' => null, 'salesman_account_id' => null,
            'cost_center_id' => null, 'linked_store_id' => null, 'invoice_book_id' => null, 'expenses_percent' => 0,
            'depreciation_rate' => 0, 'depreciation_account_id' => null, 'depreciation_opening' => 0,
            'reconcile_balance' => null, 'reconcile_date' => null, 'notes' => null,
        ];
    }

    protected function toForm(CompanyModel $record): array
    {
        $data = parent::toForm($record);
        $data['reconcile_date'] = $record->reconcile_date?->toDateString();
        foreach (['special_discount', 'credit_limit', 'pay_ratio', 'expenses_percent', 'depreciation_rate', 'depreciation_opening', 'reconcile_balance'] as $k) {
            $data[$k] = $record->{$k} === null ? null : (float) $record->{$k};
        }

        return $data;
    }

    protected function rules(): array
    {
        $groupIds = Account::where('is_group', true)->pluck('id')->all();

        return [
            'form.id' => array_filter(['required', 'integer', 'min:1', 'max:4000000000',
                $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.accounts', 'id')]),
            'form.parent_id' => ['nullable', 'integer', Rule::in($groupIds), Rule::notIn([$this->recordId])],
            'form.name' => 'required|string|max:150',
            'form.code' => 'nullable|string|max:30',
            'form.is_group' => 'boolean',
            'form.final_account' => 'required|integer|in:0,1,2,3,4',
            'form.currency_id' => 'required|integer|exists:company.currencies,id',
            'form.security_level' => 'required|integer|min:0|max:16',
            'form.default_price_level' => 'nullable|integer|min:1|max:5',
            'form.special_discount' => 'nullable|numeric|min:0|max:100',
            'form.credit_limit' => 'nullable|numeric|min:0',
            'form.credit_days' => 'nullable|integer|min:0|max:3650',
            'form.pay_ratio' => 'nullable|numeric|min:0|max:100',
            'form.title' => 'required|integer|in:0,1,2',
            'form.address' => 'nullable|string|max:255',
            'form.phone' => 'nullable|string|max:30',
            'form.mobile' => 'nullable|string|max:30',
            'form.email' => 'nullable|email|max:100',
            'form.national_id' => 'nullable|string|max:30',
            'form.tax_number' => 'nullable|string|max:30',
            'form.commercial_register' => 'nullable|string|max:30',
            'form.tag1' => 'nullable|string|max:60', 'form.tag2' => 'nullable|string|max:60',
            'form.tag3' => 'nullable|string|max:60', 'form.tag4' => 'nullable|string|max:60',
            'form.area_id' => 'nullable|integer|exists:company.areas,id',
            'form.street' => 'nullable|string|max:60',
            'form.route' => 'nullable|string|max:60',
            'form.salesman_account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.cost_center_id' => 'nullable|integer|exists:company.cost_centers,id',
            'form.linked_store_id' => 'nullable|integer|exists:company.stores,id',
            'form.invoice_book_id' => 'nullable|integer|exists:company.invoice_books,id',
            'form.expenses_percent' => 'nullable|numeric|min:0|max:100',
            'form.depreciation_rate' => 'nullable|numeric|min:0|max:100',
            'form.depreciation_account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.depreciation_opening' => 'nullable|numeric',
            'form.reconcile_balance' => 'nullable|numeric',
            'form.reconcile_date' => 'nullable|date',
            'form.notes' => 'nullable|string|max:255',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.account'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('account.'.$k)])->all();
    }

    /** عند اختيار الحساب الأصلي لحساب جديد يُقترح الرقم التالي تحته. */
    public function updatedFormParentId($value): void
    {
        if (! $this->recordId && $value) {
            $this->form['id'] = Account::suggestNextId((int) $value);
            $parent = Account::find((int) $value);
            if ($parent) {
                $this->form['final_account'] = $parent->final_account;
            }
        }
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        /** @var Account $record */
        foreach (['special_discount', 'credit_limit', 'credit_days', 'pay_ratio', 'expenses_percent', 'depreciation_rate', 'depreciation_opening'] as $k) {
            $data[$k] = $data[$k] ?? 0;
        }

        if ($record->exists) {
            if ($data['parent_id'] && $record->isAncestorOf((int) $data['parent_id'])) {
                throw new \InvalidArgumentException('لا يكون الحساب الأصلي فرعاً من فروع هذا الحساب.');
            }
            if (! $data['is_group'] && $record->is_group && $record->children()->exists()) {
                throw new \InvalidArgumentException('لا يتحول حساب له حسابات فرعية إلى حساب فرعي.');
            }
            $hasMoves = fn () => \App\Models\Company\JournalLine::where('account_id', $record->id)->exists();
            if ($data['is_group'] && ! $record->is_group && $hasMoves()) {
                throw new \InvalidArgumentException('لا يتحول حساب عليه حركات إلى حساب رئيسي؛ انقل حركته أولاً بأداة نقل حركة حساب.');
            }
            if ((int) $data['currency_id'] !== (int) $record->currency_id && $hasMoves()) {
                throw new \InvalidArgumentException('لا تتغير عملة حساب عليه حركات.');
            }
            unset($data['id']);
        }

        $record->fill($data);
        $record->save();
    }

    public function render()
    {
        $accounts = Account::orderBy('tree_code')->get(['id', 'name', 'is_group']);

        return view('livewire.cards.account', [
            'groups' => $accounts->where('is_group', true),
            'leafs' => $accounts->where('is_group', false),
            'currencies' => Currency::orderBy('id')->get(['id', 'name']),
            'areas' => Area::orderBy('id')->get(['id', 'name', 'kind']),
            'costCenters' => CostCenter::orderBy('id')->get(['id', 'name']),
            'stores' => Store::orderBy('id')->get(['id', 'name']),
            'books' => InvoiceBook::orderBy('id')->get(['id', 'name']),
            'priceNames' => Setting::get('price_names', []),
            'tagNames' => Setting::get('account_tag_names', []),
            'balance' => $this->recordId ? Ledger::treeBalance($this->recordId) : null,
        ]);
    }
}
