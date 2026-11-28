<?php

namespace App\Livewire\Cards;

use App\Models\Company\CompanyModel;
use App\Models\Company\ItemCategory;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** بطاقة صنف رئيسي: شجرة الأصناف برقم يدوي شجري كالحسابات. */
#[Title('فتح وتعديل بطاقة صنف رئيسي')]
class CategoryCard extends CardComponent
{
    protected function model(): string
    {
        return ItemCategory::class;
    }

    protected function orderColumn(): string
    {
        return 'tree_code';
    }

    protected function defaults(): array
    {
        return ['id' => ItemCategory::suggestNextId(null), 'parent_id' => null, 'name' => '', 'code' => null];
    }

    protected function rules(): array
    {
        return [
            'form.id' => ['required', 'integer', 'min:1', 'max:4000000000', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.item_categories', 'id')],
            'form.parent_id' => ['nullable', 'integer', 'exists:company.item_categories,id', Rule::notIn([$this->recordId])],
            'form.name' => 'required|string|max:100',
            'form.code' => 'nullable|string|max:30',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.category'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('category.'.$k)])->all();
    }

    public function updatedFormParentId($value): void
    {
        if (! $this->recordId) {
            $this->form['id'] = ItemCategory::suggestNextId($value ? (int) $value : null);
        }
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            if ($data['parent_id'] && $record->isAncestorOf((int) $data['parent_id'])) {
                throw new \InvalidArgumentException('لا يكون الصنف الأصلي فرعاً من فروع هذا الصنف.');
            }
            unset($data['id']);
        }
        $record->fill($data)->save();
    }

    public function render()
    {
        $all = ItemCategory::orderBy('tree_code')->get(['id', 'name', 'tree_code']);

        return view('livewire.cards.simple', [
            'title' => lbl('category._title'),
            'fields' => [
                ['id', 'number'], ['name', 'text'],
                ['parent_id', 'select', $all->mapWithKeys(fn ($c) => [$c->id => str_repeat('— ', substr_count($c->tree_code, '.')).$c->id.' '.$c->name])->all(), true, true],
                ['code', 'text'],
            ],
            'prefix' => 'category',
        ]);
    }
}
