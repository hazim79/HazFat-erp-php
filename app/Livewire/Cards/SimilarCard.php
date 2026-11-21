<?php

namespace App\Livewire\Cards;

use App\Models\Company\CompanyModel;
use App\Models\Company\Item;
use App\Models\Company\SimilarGroup;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** بطاقة تشابه مواد (Similar في المرجع): مجموعة مواد بديلة لبعضها. */
#[Title('فتح وتعديل بطاقة تشابه مواد')]
class SimilarCard extends CardComponent
{
    /** @var list<int|string> */
    public array $itemIds = [];

    public ?string $addItem = null;

    protected function model(): string
    {
        return SimilarGroup::class;
    }

    protected function defaults(): array
    {
        return ['id' => ((int) SimilarGroup::max('id')) + 1, 'name' => '', 'notes' => null];
    }

    public function newRecord(): void
    {
        parent::newRecord();
        $this->itemIds = [];
    }

    protected function afterLoad(CompanyModel $record): void
    {
        $this->itemIds = $record->items()->pluck('items.id')->all();
    }

    protected function rules(): array
    {
        return [
            'form.id' => ['required', 'integer', 'min:1', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.similar_groups', 'id')],
            'form.name' => 'required|string|max:100',
            'form.notes' => 'nullable|string|max:255',
            'itemIds' => 'array|min:2',
            'itemIds.*' => 'integer|exists:company.items,id',
        ];
    }

    protected function attributes(): array
    {
        return ['form.name' => lbl('similar.name'), 'itemIds' => lbl('similar.items')];
    }

    public function addSelected(): void
    {
        $id = (int) $this->addItem;
        if ($id && ! in_array($id, array_map('intval', $this->itemIds), true) && Item::whereKey($id)->exists()) {
            $this->itemIds[] = $id;
        }
        $this->addItem = null;
    }

    public function removeItem(int $id): void
    {
        $this->itemIds = array_values(array_filter($this->itemIds, fn ($x) => (int) $x !== $id));
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            unset($data['id']);
        }
        $record->fill($data)->save();
        $record->items()->sync(array_map('intval', $this->itemIds));
    }

    protected function destroy(CompanyModel $record): void
    {
        $record->items()->detach();
        $record->delete();
    }

    public function render()
    {
        return view('livewire.cards.similar', [
            'items' => Item::orderBy('id')->limit(2000)->get(['id', 'name']),
            'chosen' => Item::whereIn('id', $this->itemIds)->orderBy('id')->get(['id', 'name']),
        ]);
    }
}
