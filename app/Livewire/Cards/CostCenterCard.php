<?php

namespace App\Livewire\Cards;

use App\Models\Company\CompanyModel;
use App\Models\Company\CostCenter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** بطاقة مشروع / مركز تكلفة (ProjectCard في المرجع). */
#[Title('فتح وتعديل بطاقة مشروع')]
class CostCenterCard extends CardComponent
{
    protected function model(): string
    {
        return CostCenter::class;
    }

    protected function defaults(): array
    {
        return ['id' => ((int) CostCenter::max('id')) + 1, 'parent_id' => null, 'is_group' => false, 'name' => '', 'notes' => null];
    }

    protected function rules(): array
    {
        return [
            'form.id' => ['required', 'integer', 'min:1', 'max:65000', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.cost_centers', 'id')],
            'form.parent_id' => ['nullable', 'integer', Rule::in(CostCenter::where('is_group', true)->pluck('id')->all()), Rule::notIn([$this->recordId])],
            'form.is_group' => 'boolean',
            'form.name' => 'required|string|max:100',
            'form.notes' => 'nullable|string|max:255',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.cost_center'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('cost_center.'.$k)])->all();
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            unset($data['id']);
            if (! $data['is_group'] && CostCenter::where('parent_id', $record->id)->exists()) {
                throw new \InvalidArgumentException('لا يتحول مشروع له مشاريع فرعية إلى مشروع فرعي.');
            }
        }
        $record->fill($data)->save();
    }

    public function delete(): void
    {
        if (CostCenter::where('parent_id', $this->recordId)->exists()) {
            $this->error = 'لا يُحذف مشروع له مشاريع فرعية.';

            return;
        }
        parent::delete();
    }

    public function render()
    {
        return view('livewire.cards.simple', [
            'title' => lbl('cost_center._title'),
            'fields' => [
                ['id', 'number'], ['name', 'text'],
                ['parent_id', 'select', CostCenter::where('is_group', true)->orderBy('id')->pluck('name', 'id')->all()],
                ['is_group', 'checkbox'], ['notes', 'text'],
            ],
            'prefix' => 'cost_center',
        ]);
    }
}
