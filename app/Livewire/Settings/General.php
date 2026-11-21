<?php

namespace App\Livewire\Settings;

use App\Models\Company\Account;
use App\Models\Company\Setting;
use App\Support\Menu;
use Livewire\Attributes\Title;
use Livewire\Component;

/** تصميم ثوابت عامة (Configure / ConfigForm في النظام المرجعي). */
#[Title('تصميم ثوابت عامة')]
class General extends Component
{
    private const KEYS = [
        'price_names', 'item_tag_names', 'account_tag_names', 'default_cash_account_id', 'funds_account_id',
        'items_account_id', 'papers_account_id', 'period_start', 'period_end', 'min_profit_percent',
        'max_profit_percent', 'date_type', 'show_cost_center', 'show_currency', 'message_after_save',
        'tax_mode', 'tax_rate', 'report_header', 'payment_cards', 'desktop_shortcuts',
    ];

    /** @var array<string, mixed> */
    public array $s = [];

    public ?string $message = null;

    public function mount(): void
    {
        foreach (self::KEYS as $key) {
            $this->s[$key] = Setting::get($key);
        }
        $this->s['report_header'] = array_pad((array) $this->s['report_header'], 5, '');
        $cards = (array) $this->s['payment_cards'];
        $this->s['payment_cards'] = array_pad($cards, 5, ['name' => '', 'account_id' => null]);
        $this->s['desktop_shortcuts'] = (array) $this->s['desktop_shortcuts'];
    }

    public function save(): void
    {
        $this->validate([
            's.price_names' => 'required|array|size:5', 's.price_names.*' => 'required|string|max:30',
            's.item_tag_names' => 'required|array|size:4', 's.item_tag_names.*' => 'required|string|max:30',
            's.account_tag_names' => 'required|array|size:4', 's.account_tag_names.*' => 'required|string|max:30',
            's.default_cash_account_id' => 'nullable|integer|exists:company.accounts,id',
            's.funds_account_id' => 'nullable|integer|exists:company.accounts,id',
            's.items_account_id' => 'nullable|integer|exists:company.accounts,id',
            's.papers_account_id' => 'nullable|integer|exists:company.accounts,id',
            's.period_start' => 'required|date',
            's.period_end' => 'required|date|after_or_equal:s.period_start',
            's.min_profit_percent' => 'required|numeric|min:0|max:1000',
            's.max_profit_percent' => 'required|numeric|min:0|max:1000',
            's.date_type' => 'required|in:gregorian,hijri',
            's.show_cost_center' => 'boolean', 's.show_currency' => 'boolean', 's.message_after_save' => 'boolean',
            's.tax_mode' => 'required|in:none,item,invoice,both',
            's.tax_rate' => 'required|numeric|min:0|max:100',
            's.report_header' => 'array|max:5', 's.report_header.*' => 'nullable|string|max:190',
            's.payment_cards' => 'array|max:5',
            's.payment_cards.*.name' => 'nullable|string|max:30',
            's.payment_cards.*.account_id' => 'nullable|integer|exists:company.accounts,id|required_with:s.payment_cards.*.name',
            's.desktop_shortcuts' => 'array|max:20', 's.desktop_shortcuts.*' => 'string|max:100',
        ], [], [
            's.period_start' => 'بدء الفترة المحاسبية', 's.period_end' => 'انتهاء الفترة المحاسبية',
            's.payment_cards.*.account_id' => 'حساب البطاقة',
        ]);

        $values = $this->s;
        $values['report_header'] = array_values(array_filter($values['report_header'], fn ($l) => trim((string) $l) !== ''));
        $values['payment_cards'] = array_values(array_filter($values['payment_cards'], fn ($c) => trim((string) ($c['name'] ?? '')) !== ''));

        foreach (self::KEYS as $key) {
            Setting::put($key, $values[$key]);
        }

        $this->message = 'تم حفظ الثوابت العامة.';
    }

    public function render()
    {
        $menus = Menu::for(auth()->user());

        return view('livewire.settings.general', [
            'accounts' => Account::orderBy('tree_code')->get(['id', 'name', 'is_group']),
            'menuItems' => Menu::byPermission($menus),
        ]);
    }
}
