<?php

namespace App\Livewire\Cards;

use App\Models\Company\Item;
use App\Models\Company\ItemType;
use Livewire\Attributes\Title;
use Livewire\Component;

/** أنواع المواد: الأنواع الأساسية ثابتة، ويضيف المستخدم أنواعاً بسلوك أحدها. */
#[Title('أنواع المواد')]
class ItemTypes extends Component
{
    public string $name = '';

    public string $behavior = 'stock';

    public ?string $message = null;

    public ?string $error = null;

    public function add(): void
    {
        $this->validate([
            'name' => 'required|string|max:60|unique:company.item_types,name',
            'behavior' => 'required|in:'.implode(',', array_keys(ItemType::BEHAVIORS)),
        ], [], ['name' => 'اسم النوع', 'behavior' => 'السلوك']);

        ItemType::create(['id' => max(100, (int) ItemType::max('id') + 1), 'name' => $this->name, 'behavior' => $this->behavior]);
        $this->message = "أُضيف النوع: {$this->name}";
        $this->reset('name', 'error');
    }

    public function remove(int $id): void
    {
        $type = ItemType::findOrFail($id);
        if ($type->is_system) {
            $this->error = 'الأنواع الأساسية لا تُحذف.';

            return;
        }
        if (Item::where('item_type_id', $id)->exists()) {
            $this->error = 'لا يُحذف نوع مستخدم في مواد.';

            return;
        }
        $type->delete();
        $this->message = 'تم حذف النوع.';
    }

    public function render()
    {
        return view('livewire.cards.item-types', [
            'types' => ItemType::orderBy('id')->get()->map(fn ($t) => $t->setAttribute('items_count', Item::where('item_type_id', $t->id)->count())),
        ]);
    }
}
