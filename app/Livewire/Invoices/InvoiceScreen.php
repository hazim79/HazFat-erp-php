<?php

namespace App\Livewire\Invoices;

use App\Livewire\Cards\CardComponent;
use App\Livewire\Entries\JournalScreen;
use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\CostCenter;
use App\Models\Company\Currency;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceBook;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\ItemUnit;
use App\Models\Company\Recipe;
use App\Models\Company\Setting;
use App\Models\Company\Store;
use App\Support\Inventory\InvoiceService;
use App\Support\Inventory\PriceProposals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * شاشة الفاتورة الموحّدة لكل الأنواع، تُفتح من تصميم فواتير (ConfigBill) يحدد الأنواع المسموحة
 * وحساباتها وقيمها الافتراضية وخياراتها. F5 حفظ، PgUp/PgDn تنقل بين فواتير التصميم، F8 حذف.
 */
class InvoiceScreen extends CardComponent
{
    #[\Livewire\Attributes\Locked]
    public int $typeId = 1;

    public array $lines = [];

    /** نموذج التصنيع المختار ومضاعفه (النوع 8). */
    public string $recipeId = '';

    public string $recipeMultiplier = '1';

    /** أسعار البيع المقترحة بعد تغيّر الكلفة، بانتظار موافقة المستخدم. */
    public array $priceProposals = [];

    /** @var array<int, string> مفاتيح الأسعار التي وافق عليها المستخدم */
    public array $approvedPrices = [];

    /** آخر فاتورة محفوظة (تطبعها F3 بعد الانتقال لفاتورة جديدة). */
    public ?int $lastSavedId = null;

    /** لقطة الكلفة قبل الحفظ (داخل الطلب نفسه). */
    private array $costSnapshot = [];

    public function mount(?int $type = null, ?int $id = null): void
    {
        $this->typeId = (int) ($type ?? 1);
        $design = $this->design();
        $user = auth()->user();
        $kinds = $design->allowed_kinds ?? [];
        abort_unless($user->hasPermission($design->permissionKey())
            || (in_array(Invoice::TRANSFER, $kinds, true) && $user->hasPermission('invoice.transfer'))
            || (in_array(Invoice::MANUFACTURING, $kinds, true) && $user->hasPermission('manufacturing.run')),
            403, 'لا تملك صلاحية هذا التصميم.');
        $id ? $this->load($id) : $this->newRecord();
    }

    protected function design(): InvoiceType
    {
        return InvoiceType::findOrFail($this->typeId);
    }

    protected function model(): string
    {
        return Invoice::class;
    }

    protected function query(): Builder
    {
        return Invoice::query()->where('invoice_type_id', $this->typeId);
    }

    protected function searchColumns(): array
    {
        return ['doc_no', 'notes'];
    }

    protected function defaults(): array
    {
        $t = $this->design();
        $kind = (int) $t->default_kind;
        $currency = $t->default_currency_id ?: (Currency::where('is_local', true)->value('id') ?? 1);

        return [
            'kind' => $kind, 'serial_no' => null, 'book_id' => $t->default_book_id ?? 1, 'doc_no' => null,
            'date' => JournalScreen::defaultDate(), 'account_id' => $t->default_account_id, 'store_id' => $t->default_store_id ?? 1,
            'to_store_id' => null, 'cash_account_id' => $t->cash_account_id ?? Setting::get('default_cash_account_id'),
            'pay_type' => (int) $t->default_pay_type, 'price_level' => $t->default_price_level ?? 1,
            'discount_type' => 0, 'discount_value' => 0, 'tax_rate' => (float) Setting::get('tax_rate', 0),
            'expense_amount' => 0, 'expense_debit_account_id' => null, 'expense_credit_account_id' => null,
            'paid_amount' => 0, 'currency_id' => $currency, 'rate' => (float) (Currency::whereKey($currency)->value('rate') ?? 1),
            'cost_center_id' => null, 'due_date' => null, 'notes' => null,
        ];
    }

    protected function rules(): array
    {
        $kinds = implode(',', $this->design()->allowed_kinds ?? [0]);

        return [
            'form.kind' => "required|integer|in:{$kinds}",
            'form.book_id' => 'required|integer|exists:company.invoice_books,id',
            'form.doc_no' => 'nullable|string|max:30',
            'form.date' => 'required|date',
            'form.account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.store_id' => 'required|integer|exists:company.stores,id',
            'form.to_store_id' => 'nullable|integer|exists:company.stores,id',
            'form.cash_account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.pay_type' => 'required|integer|in:0,1',
            'form.price_level' => 'nullable|integer|min:1|max:5',
            'form.discount_type' => 'required|integer|in:0,1,2,3',
            'form.discount_value' => 'nullable|numeric|min:0',
            'form.tax_rate' => 'nullable|numeric|min:0|max:100',
            'form.expense_amount' => 'nullable|numeric|min:0',
            'form.expense_debit_account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.expense_credit_account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.paid_amount' => 'nullable|numeric|min:0',
            'form.currency_id' => 'required|integer|exists:company.currencies,id',
            'form.rate' => 'required|numeric|gt:0',
            'form.cost_center_id' => 'nullable|integer|exists:company.cost_centers,id',
            'form.due_date' => 'nullable|date',
            'form.notes' => 'nullable|string|max:255',
            'lines.*.qty' => 'nullable|numeric|min:0',
            'lines.*.price' => 'nullable|numeric|min:0',
            'lines.*.line_discount' => 'nullable|numeric|min:0',
            'lines.*.notes' => 'nullable|string|max:255',
        ];
    }

    protected function attributes(): array
    {
        return ['form.kind' => 'نوع الفاتورة', 'form.date' => 'التاريخ', 'form.account_id' => 'الحساب', 'form.store_id' => 'المستودع',
            'form.to_store_id' => 'المستودع المستلم', 'form.rate' => 'سعر التعادل', 'form.book_id' => 'الدفتر'];
    }

    public function newRecord(): void
    {
        $keep = $this->form ? ['kind' => $this->form['kind'] ?? null, 'date' => $this->form['date'] ?? null] : [];
        parent::newRecord();
        // بعد الحفظ يبقى النوع (وكذلك التاريخ إن اختير "الحفاظ على التاريخ بعد الحفظ")
        if ($keep['kind'] ?? null) {
            $this->form['kind'] = $keep['kind'];
        }
        if (($keep['date'] ?? null) && $this->design()->hasOption('keep_date_after_save')) {
            $this->form['date'] = $keep['date'];
        }
        $this->lines = [];
        $this->recipeId = '';
        $this->recipeMultiplier = '1';
        $this->padRows();
    }

    protected function toForm(CompanyModel $record): array
    {
        /** @var Invoice $record */
        $data = parent::toForm($record);
        $data['date'] = $record->date?->toDateString();
        $data['due_date'] = $record->due_date?->toDateString();
        foreach (['discount_value', 'tax_rate', 'expense_amount', 'paid_amount', 'rate'] as $k) {
            $data[$k] = (float) $record->{$k};
        }

        return $data;
    }

    protected function afterLoad(CompanyModel $record): void
    {
        /** @var Invoice $record */
        $this->lines = $record->lines()->whereNull('parent_line_id')->get()->map(fn ($l) => [
            'item' => (string) $l->item_id, 'item_id' => $l->item_id, 'unit_no' => $l->unit_no, 'qty' => (float) $l->qty,
            'price' => (float) $l->price, 'line_discount' => (float) $l->line_discount ?: '', 'notes' => (string) $l->notes,
            'direction' => (int) ($l->direction ?? 0), 'is_bonus' => $l->is_bonus,
        ])->all();
        $this->padRows();
    }

    private function blankRow(): array
    {
        return ['item' => '', 'item_id' => null, 'unit_no' => 1, 'qty' => '', 'price' => '', 'line_discount' => '', 'notes' => '',
            'direction' => 0, 'is_bonus' => false];
    }

    private function padRows(): void
    {
        $filled = count(array_filter($this->lines, fn ($r) => ! empty($r['item_id'])));
        while (count($this->lines) < max(6, $filled + 1)) {
            $this->lines[] = $this->blankRow();
        }
    }

    public function removeRow(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        $this->padRows();
    }

    /** كتابة رقم المادة أو رمزها أو الباركود يجلب المادة ووحدتها وسعرها. */
    public function updatedLines($value, $key): void
    {
        [$index, $field] = array_pad(explode('.', (string) $key, 2), 2, null);
        $index = (int) $index;

        if ($field === 'item') {
            $this->resolveItem($index, trim((string) $value));
        } elseif ($field === 'unit_no' && ! empty($this->lines[$index]['item_id'])) {
            $this->lines[$index]['price'] = $this->suggestPrice((int) $this->lines[$index]['item_id'], (int) $value);
        }
        $this->padRows();
    }

    private function resolveItem(int $index, string $term): void
    {
        $row = &$this->lines[$index];
        if ($term === '') {
            $row = $this->blankRow();

            return;
        }
        $unitNo = 1;
        $barcode = ItemBarcode::where('barcode', $term)->first();
        $item = $barcode ? Item::find($barcode->item_id) : null;
        $unitNo = $barcode?->unit_no ?? 1;
        if (! $item && ctype_digit($term)) {
            $item = Item::find((int) $term);
        }
        $item ??= Item::where('code', $term)->first();
        if (! $item) {
            $this->error = "لا توجد مادة بالرقم أو الرمز أو الباركود: {$term}";
            $row['item_id'] = null;

            return;
        }
        $this->error = null;
        $row['item'] = (string) $item->id;
        $row['item_id'] = $item->id;
        $row['unit_no'] = $unitNo;
        if ($row['qty'] === '' || $row['qty'] === null) {
            $row['qty'] = (float) $this->design()->default_quantity ?: 1;
        }
        $row['price'] = $this->suggestPrice($item->id, $unitNo);
    }

    /** السعر المقترح: سعر البيع حسب مستوى السعر للبيع، وآخر شراء (أو الوسطي) للشراء والإدخال. */
    private function suggestPrice(int $itemId, int $unitNo): float
    {
        $item = Item::with(['prices', 'units'])->find($itemId);
        if (! $item) {
            return 0;
        }
        $kind = (int) $this->form['kind'];
        $rate = (float) ($this->form['rate'] ?: 1);
        $factor = (float) ($item->units->firstWhere('unit_no', $unitNo)?->factor ?? 1);
        if (in_array($kind, Invoice::SALE_SIDE, true)) {
            return round($item->price($unitNo, (int) ($this->form['price_level'] ?: 1)) / $rate, 4);
        }
        $cost = (float) $item->last_cost ?: (float) $item->avg_cost;

        return round($cost * $factor / $rate, 4);
    }

    /** اختيار الزبون يقترح سعره الافتراضي (BillPrice). */
    public function updatedFormAccountId($value): void
    {
        $level = $value ? Account::whereKey((int) $value)->value('default_price_level') : null;
        if ($level) {
            $this->form['price_level'] = $level;
        }
    }

    public function updatedFormCurrencyId($value): void
    {
        $rate = Currency::whereKey((int) $value)->value('rate');
        if ($rate) {
            $this->form['rate'] = (float) $rate;
        }
    }

    /** تحميل نموذج التصنيع: المواد الداخلة والناتجة × المضاعف، والمصاريف. */
    public function loadRecipe(): void
    {
        $recipe = Recipe::with(['lines', 'costs'])->find((int) $this->recipeId);
        if (! $recipe) {
            $this->error = 'اختر نموذج التصنيع.';

            return;
        }
        $mult = (float) $this->recipeMultiplier ?: 1;
        $this->lines = $recipe->lines->map(fn ($l) => [
            'item' => (string) $l->item_id, 'item_id' => $l->item_id, 'unit_no' => $l->unit_no,
            'qty' => round((float) $l->qty * $mult, 4), 'price' => '', 'line_discount' => '', 'notes' => '',
            'direction' => (int) $l->direction, 'is_bonus' => false,
        ])->all();
        $this->form['expense_amount'] = round((float) $recipe->costs->sum('amount') * $mult, 4);
        if ($recipe->store_id) {
            $this->form['store_id'] = $recipe->store_id;
        }
        $this->form['notes'] = $this->form['notes'] ?: $recipe->name.' × '.$mult;
        $this->padRows();
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        /** @var Invoice $record */
        $rows = array_values(array_filter($this->lines, fn ($r) => ! empty($r['item_id'])));
        $rows = self::emptyToNull($rows);
        unset($data['serial_no']);
        $kind = (int) $data['kind'];
        if ($kind === Invoice::MANUFACTURING && $this->recipeId !== '') {
            $data['recipe_id'] = (int) $this->recipeId;
            $data['recipe_multiplier'] = (float) $this->recipeMultiplier ?: 1;
        }
        foreach (['discount_value', 'tax_rate', 'expense_amount', 'paid_amount'] as $k) {
            $data[$k] = (float) ($data[$k] ?? 0);
        }
        $data['time'] = $record->time ?? now()->format('H:i:s');

        $ids = array_column($rows, 'item_id');
        if ($record->exists) {
            $ids = array_merge($ids, \App\Models\Company\InvoiceLine::where('invoice_id', $record->id)->pluck('item_id')->all());
        }
        $this->costSnapshot = PriceProposals::snapshot($ids);

        InvoiceService::save($record, $this->design(), $data, $rows);
    }

    protected function destroy(CompanyModel $record): void
    {
        /** @var Invoice $record */
        $this->costSnapshot = PriceProposals::snapshot($record->lines()->pluck('item_id')->all());
        InvoiceService::delete($record);
        $this->proposePrices();
    }

    protected function afterSave(CompanyModel $record): void
    {
        $this->lastSavedId = $record->getKey();
        $this->message .= ' — F3 للطباعة';
        $this->proposePrices();
    }

    /** بعد تغيّر الكلفة تُعرض أسعار البيع المقترحة على المستخدم ليوافق عليها أو يرفضها. */
    private function proposePrices(): void
    {
        $this->priceProposals = $this->costSnapshot ? PriceProposals::build($this->costSnapshot) : [];
        $this->approvedPrices = array_column($this->priceProposals, 'key');
    }

    public function approvePrices(): void
    {
        $chosen = array_values(array_filter($this->priceProposals, fn ($r) => in_array($r['key'], $this->approvedPrices, true)));
        $n = PriceProposals::apply($chosen);
        $this->priceProposals = [];
        $this->approvedPrices = [];
        $this->message = "تم اعتماد {$n} سعر بيع جديد.";
    }

    public function dismissPrices(): void
    {
        $this->priceProposals = [];
        $this->approvedPrices = [];
        $this->message = 'بقيت أسعار البيع كما هي.';
    }

    protected function savedLabel(CompanyModel $record): string
    {
        /** @var Invoice $record */
        return 'فاتورة '.Invoice::kindName($record->kind).' رقم '.$record->serial_no.' — الصافي '
            .\App\Support\Format::money($record->net, (int) (Currency::whereKey($record->currency_id)->value('decimals') ?? 0));
    }

    public function find(): void
    {
        $term = trim($this->search);
        if ($term !== '' && ctype_digit($term)) {
            $id = $this->query()->where('serial_no', (int) $term)->orderByDesc('id')->value('id');
            $id ? $this->load((int) $id) : ($this->error = "لا توجد فاتورة بالرقم {$term}");

            return;
        }
        parent::find();
    }

    /** المعاينة: المجموع، الحسم، الضريبة، الصافي، كما يحسبها الحفظ. */
    private function preview(InvoiceType $type): array
    {
        $kind = (int) $this->form['kind'];
        $total = 0.0;
        $lineTax = 0.0;
        $taxItems = in_array($type->tax_mode, ['item', 'both'], true) && in_array($kind, Invoice::POSTED, true);
        $rates = $taxItems ? Item::whereIn('id', array_filter(array_column($this->lines, 'item_id')))->pluck('tax_rate', 'id') : collect();
        foreach ($this->lines as $r) {
            if (empty($r['item_id']) || ! empty($r['is_bonus'])) {
                continue;
            }
            $value = (float) ($r['qty'] ?: 0) * (float) ($r['price'] ?: 0) - (float) ($r['line_discount'] ?: 0);
            $total += $value;
            $lineTax += $value * (float) ($rates[$r['item_id']] ?? 0) / 100;
        }
        $d = (float) ($this->form['discount_value'] ?: 0);
        $discount = match ((int) $this->form['discount_type']) {
            1 => -$d, 2 => $total * $d / 100, 3 => -$total * $d / 100, default => $d,
        };
        $invoiceTax = in_array($type->tax_mode, ['invoice', 'both'], true) && in_array($kind, Invoice::POSTED, true)
            ? ($total - $discount) * (float) ($this->form['tax_rate'] ?: 0) / 100 : 0;
        $net = $total - $discount + $lineTax + $invoiceTax;

        return ['total' => $total, 'discount' => $discount, 'tax' => $lineTax + $invoiceTax, 'net' => $net,
            'remaining' => (int) $this->form['pay_type'] === 1 ? $net - (float) ($this->form['paid_amount'] ?: 0) : 0];
    }

    public function render()
    {
        $type = $this->design();
        $kind = (int) $this->form['kind'];
        $itemIds = array_values(array_filter(array_column($this->lines, 'item_id')));
        $currency = Currency::find((int) $this->form['currency_id']);

        return view('livewire.invoices.invoice', [
            'design' => $type,
            'kind' => $kind,
            'kinds' => array_intersect_key(InvoiceType::KINDS, array_flip($type->allowed_kinds ?? [])),
            'itemNames' => Item::where('is_active', true)->orderBy('id')->pluck('name', 'id'),
            'units' => ItemUnit::whereIn('item_id', $itemIds)->orderBy('unit_no')->get()->groupBy('item_id'),
            'stock' => $type->hasOption('hide_balances') ? collect() : DB::connection('company')->table('item_stock')
                ->whereIn('item_id', $itemIds)->where('store_id', (int) $this->form['store_id'])->pluck('qty', 'item_id'),
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'stores' => Store::orderBy('id')->get(['id', 'name']),
            'books' => InvoiceBook::orderBy('id')->get(['id', 'name']),
            'currencies' => Currency::orderBy('id')->get(['id', 'name']),
            'costCenters' => CostCenter::orderBy('id')->get(['id', 'name']),
            'priceNames' => Setting::get('price_names', []),
            'recipes' => $kind === Invoice::MANUFACTURING ? Recipe::orderBy('id')->get(['id', 'name']) : collect(),
            'totals' => $this->preview($type),
            'printUrl' => ($id = $this->recordId ?: $this->lastSavedId) ? route('print.invoice', ['id' => $id]) : '',
            'decimals' => (int) ($currency?->decimals ?? 0),
            'accountBalance' => ! $type->hasOption('hide_balances') && $this->form['account_id']
                ? (float) Account::whereKey((int) $this->form['account_id'])->value('balance') : null,
        ])->title($type->name);
    }
}
