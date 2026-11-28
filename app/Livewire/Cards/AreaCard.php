<?php

namespace App\Livewire\Cards;

use App\Models\Company\Account;
use App\Models\Company\Area;
use App\Models\Company\CompanyModel;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** تعريف المناطق والشوارع (AreaCard في المرجع): منطقة ← شارع/خط. */
#[Title('تعريف المناطق والشوارع')]
class AreaCard extends CardComponent
{
    protected function model(): string
    {
        return Area::class;
    }

    protected function defaults(): array
    {
        return ['id' => ((int) Area::max('id')) + 1, 'parent_id' => null, 'kind' => 1, 'name' => ''];
    }

    protected function rules(): array
    {
        return [
            'form.id' => ['required', 'integer', 'min:1', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.areas', 'id')],
            'form.parent_id' => ['nullable', 'integer', Rule::in(Area::where('kind', 1)->pluck('id')->all()), Rule::notIn([$this->recordId]), 'required_if:form.kind,2'],
            'form.kind' => 'required|integer|in:1,2',
            'form.name' => 'required|string|max:100',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.area'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('area.'.$k)])->all();
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            unset($data['id']);
        }
        if ((int) $data['kind'] === 1) {
            $data['parent_id'] = null;
        }
        $record->fill($data)->save();
    }

    public function delete(): void
    {
        if (Area::where('parent_id', $this->recordId)->exists() || Account::where('area_id', $this->recordId)->exists()) {
            $this->error = 'لا تُحذف منطقة فيها شوارع أو مرتبطة بحسابات.';

            return;
        }
        parent::delete();
    }

    public function render()
    {
        return view('livewire.cards.simple', [
            'title' => lbl('area._title'),
            'fields' => [
                ['id', 'number'], ['name', 'text'], ['kind', 'select', Area::KINDS, false],
                ['parent_id', 'select', Area::where('kind', 1)->orderBy('id')->pluck('name', 'id')->all()],
            ],
            'prefix' => 'area',
        ]);
    }
}
