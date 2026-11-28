<?php

namespace App\Livewire\Tools;

use App\Models\Company\Account;
use App\Models\Company\Item;
use App\Models\Company\ItemCategory;
use App\Models\Company\ItemType;
use App\Models\Company\Setting;
use App\Support\Inventory\PriceProposals;
use App\Support\Tools\Services as ServiceTools;
use Livewire\Attributes\Title;
use Livewire\Component;

/** الخدمات المتفرقة: نقل حركة حساب، نقل حركة مادة، التسعير الجماعي. */
#[Title('خدمات متفرقة')]
class Services extends Component
{
    public string $tab = 'account';

    public array $acc = ['from' => null, 'to' => null, 'from_date' => null, 'to_date' => null];

    public array $item = ['from' => null, 'to' => null, 'from_date' => null, 'to_date' => null];

    public array $filter = ['category_id' => null, 'item_type_id' => null];

    /** مستوى السعر => [mode, value] */
    public array $rules = [];

    /** الأسعار المقترحة والمختار منها للاعتماد. */
    public array $proposals = [];

    public array $chosen = [];

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        foreach (range(1, 5) as $level) {
            $this->rules[$level] = ['mode' => 'keep', 'value' => null];
        }
    }

    public function moveAccount(): void
    {
        $this->reset('message', 'error');
        try {
            $n = ServiceTools::moveAccount((int) $this->acc['from'], (int) $this->acc['to'], $this->acc['from_date'] ?: null, $this->acc['to_date'] ?: null);
            $this->message = "نُقل {$n} سطر قيد من الحساب {$this->acc['from']} إلى الحساب {$this->acc['to']}، وأُعيد بناء الأرصدة.";
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function moveItem(): void
    {
        $this->reset('message', 'error');
        try {
            $n = ServiceTools::moveItem((int) $this->item['from'], (int) $this->item['to'], $this->item['from_date'] ?: null, $this->item['to_date'] ?: null);
            $this->message = "نُقل {$n} سطر فاتورة من المادة {$this->item['from']} إلى المادة {$this->item['to']}، وأُعيد احتساب الكلفة والأرصدة.";
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function proposePrices(): void
    {
        $this->reset('message', 'error', 'proposals', 'chosen');
        try {
            $this->proposals = ServiceTools::repricing($this->filter, $this->rules);
            $this->chosen = array_column($this->proposals, 'key');
            $this->message = $this->proposals ? 'راجع الأسعار المقترحة، وألغِ تحديد ما لا تريده، ثم اعتمد.' : 'لا تتغير أي أسعار بهذه القواعد.';
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function applyPrices(): void
    {
        $rows = array_values(array_filter($this->proposals, fn ($p) => in_array($p['key'], $this->chosen, true)));
        $n = PriceProposals::apply($rows);
        $this->reset('proposals', 'chosen', 'error');
        $this->message = "اعتُمد {$n} سعراً جديداً.";
    }

    public function render()
    {
        $items = Item::orderBy('id')->limit(5000)->pluck('name', 'id');

        return view('livewire.tools.services', [
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'itemNames' => $items,
            'categories' => ItemCategory::orderBy('tree_code')->get(['id', 'name', 'tree_code']),
            'types' => ItemType::orderBy('id')->pluck('name', 'id'),
            'modes' => ServiceTools::PRICE_MODES,
            'priceNames' => Setting::get('price_names', []),
        ]);
    }
}
