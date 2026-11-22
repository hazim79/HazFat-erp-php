<?php

namespace App\Livewire\Pos;

use App\Models\Company\Account;
use App\Models\Company\InvoiceBook;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\PaymentMethod;
use App\Models\Company\PosTerminal;
use App\Models\Company\Setting;
use App\Models\Company\Store;
use App\Support\Pos\PosService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

/** تعريفات نقاط البيع: الأجهزة، ووسائل الدفع، وحساب فروقات الصندوق، وقواعد نقاط الولاء. */
#[Title('تعريفات نقاط البيع')]
class Setup extends Component
{
    public array $terminals = [];

    public array $methods = [];

    public array $settings = [];

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->terminals = PosTerminal::orderBy('id')->get()->map(fn ($t) => array_merge($t->only([
            'id', 'name', 'invoice_type_id', 'store_id', 'cash_account_id', 'book_id', 'price_level', 'default_account_id',
            'scale_prefix', 'scale_item_digits', 'scale_value_digits', 'scale_value_type', 'receipt_paper', 'auto_print', 'is_active',
        ]), ['favorites' => implode(',', $t->favorites ?? []), 'default_account_id' => (string) $t->default_account_id]))->all();
        $this->methods = PaymentMethod::orderBy('sort')->get()->map(fn ($m) => array_merge($m->only(['id', 'name', 'kind', 'is_active', 'sort']),
            ['account_id' => (string) $m->account_id]))->all();
        $loyalty = PosService::loyalty();
        $this->settings = [
            'pos_difference_account_id' => (string) Setting::get('pos_difference_account_id', ''),
            'loyalty_account_id' => (string) Setting::get('loyalty_account_id', ''),
            'earn_per' => $loyalty['earn_per'], 'point_value' => $loyalty['point_value'],
        ];
    }

    public function addTerminal(): void
    {
        $this->terminals[] = ['id' => max(array_merge([0], array_column($this->terminals, 'id'))) + 1, 'name' => 'كاشير جديد',
            'invoice_type_id' => 1, 'store_id' => 1, 'cash_account_id' => Setting::get('default_cash_account_id', 181), 'book_id' => 1,
            'price_level' => 3, 'default_account_id' => '', 'favorites' => '', 'scale_prefix' => '', 'scale_item_digits' => 5,
            'scale_value_digits' => 5, 'scale_value_type' => 'weight', 'receipt_paper' => '80mm', 'auto_print' => true, 'is_active' => true];
    }

    public function addMethod(): void
    {
        $this->methods[] = ['id' => max(array_merge([0], array_column($this->methods, 'id'))) + 1, 'name' => 'وسيلة جديدة', 'kind' => 'card',
            'account_id' => '', 'is_active' => true, 'sort' => count($this->methods) + 1];
    }

    public function save(): void
    {
        $this->message = $this->error = null;
        $this->validate([
            'terminals.*.name' => 'required|string|max:60',
            'terminals.*.invoice_type_id' => 'required|integer|exists:company.invoice_types,id',
            'terminals.*.store_id' => 'required|integer|exists:company.stores,id',
            'terminals.*.cash_account_id' => 'required|integer|exists:company.accounts,id',
            'terminals.*.book_id' => 'required|integer|exists:company.invoice_books,id',
            'terminals.*.price_level' => 'required|integer|min:1|max:5',
            'terminals.*.default_account_id' => 'nullable|integer|exists:company.accounts,id',
            'terminals.*.favorites' => ['nullable', 'regex:/^[\d,\s]*$/'],
            'terminals.*.scale_prefix' => 'nullable|digits_between:1,3',
            'terminals.*.scale_item_digits' => 'required|integer|min:3|max:7',
            'terminals.*.scale_value_digits' => 'required|integer|min:3|max:6',
            'terminals.*.scale_value_type' => 'required|in:weight,price',
            'terminals.*.receipt_paper' => 'required|in:80mm,A5,A4',
            'methods.*.name' => 'required|string|max:60',
            'methods.*.kind' => 'required|in:'.implode(',', array_keys(PaymentMethod::KINDS)),
            'methods.*.account_id' => 'nullable|integer|exists:company.accounts,id',
            'settings.pos_difference_account_id' => 'nullable|integer|exists:company.accounts,id',
            'settings.loyalty_account_id' => 'nullable|integer|exists:company.accounts,id',
            'settings.earn_per' => 'required|numeric|gt:0',
            'settings.point_value' => 'required|numeric|gt:0',
        ], [], ['terminals.*.cash_account_id' => 'صندوق نقطة البيع', 'terminals.*.favorites' => 'المواد المفضلة']);

        DB::connection('company')->transaction(function () {
            foreach ($this->terminals as $t) {
                $favorites = array_values(array_filter(array_map('intval', preg_split('/[,\s]+/', (string) $t['favorites']))));
                $favorites = Item::whereIn('id', $favorites)->pluck('id')->all();
                $row = PosTerminal::find($t['id']) ?? new PosTerminal(['id' => $t['id']]);
                $row->fill(array_merge($t, ['favorites' => $favorites, 'default_account_id' => $t['default_account_id'] ?: null,
                    'scale_prefix' => $t['scale_prefix'] ?: null, 'auto_print' => (bool) $t['auto_print'], 'is_active' => (bool) $t['is_active']]))->save();
            }
            foreach ($this->methods as $m) {
                $row = PaymentMethod::find($m['id']) ?? new PaymentMethod(['id' => $m['id']]);
                $row->fill(array_merge($m, ['account_id' => $m['account_id'] ?: null, 'is_active' => (bool) $m['is_active']]))->save();
            }
            Setting::put('pos_difference_account_id', $this->settings['pos_difference_account_id'] ? (int) $this->settings['pos_difference_account_id'] : null);
            Setting::put('loyalty_account_id', $this->settings['loyalty_account_id'] ? (int) $this->settings['loyalty_account_id'] : null);
            Setting::put('loyalty', ['earn_per' => (float) $this->settings['earn_per'], 'point_value' => (float) $this->settings['point_value']]);
        });
        $this->message = 'تم حفظ تعريفات نقاط البيع.';
        $this->mount();
    }

    public function render()
    {
        return view('livewire.pos.setup', [
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'designs' => InvoiceType::orderBy('menu_order')->get()->filter(fn ($t) => in_array(0, $t->allowed_kinds ?? [], true))->pluck('name', 'id'),
            'stores' => Store::orderBy('id')->pluck('name', 'id'),
            'books' => InvoiceBook::orderBy('id')->pluck('name', 'id'),
            'priceNames' => Setting::get('price_names', []),
            'kinds' => PaymentMethod::KINDS,
        ]);
    }
}
