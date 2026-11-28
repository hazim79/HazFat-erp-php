<?php

namespace App\Livewire\Cards;

use App\Models\Company\CompanyModel;
use App\Models\Company\Currency;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** بطاقة عملة (CurrencyCard في المرجع). العملة المحلية واحدة وسعرها 1. */
#[Title('فتح بطاقة عملة')]
class CurrencyCard extends CardComponent
{
    protected function model(): string
    {
        return Currency::class;
    }

    protected function defaults(): array
    {
        return [
            'id' => ((int) Currency::max('id')) + 1, 'name' => '', 'name_plural' => null, 'part_name' => null,
            'part_plural' => null, 'symbol' => null, 'rate' => 1, 'decimals' => 2, 'is_local' => false,
        ];
    }

    protected function toForm(CompanyModel $record): array
    {
        $data = parent::toForm($record);
        $data['rate'] = (float) $record->rate;

        return $data;
    }

    protected function rules(): array
    {
        return [
            'form.id' => ['required', 'integer', 'min:1', 'max:999', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.currencies', 'id')],
            'form.name' => 'required|string|max:50',
            'form.name_plural' => 'nullable|string|max:50',
            'form.part_name' => 'nullable|string|max:50',
            'form.part_plural' => 'nullable|string|max:50',
            'form.symbol' => 'nullable|string|max:10',
            'form.rate' => 'required|numeric|gt:0',
            'form.decimals' => 'required|integer|min:0|max:4',
            'form.is_local' => 'boolean',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.currency'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('currency.'.$k)])->all();
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            unset($data['id']);
        }
        $wasLocal = (bool) $record->is_local;
        if ($wasLocal && ! $data['is_local']) {
            throw new \InvalidArgumentException('لا بد من عملة محلية واحدة: اجعل عملة أخرى محلية بدلاً منها.');
        }
        if ($data['is_local']) {
            $data['rate'] = 1;
            Currency::where('is_local', true)->whereKeyNot($record->getKey())->get()->each->update(['is_local' => false]);
        }
        $record->fill($data)->save();
    }

    public function delete(): void
    {
        if ($this->recordId && Currency::whereKey($this->recordId)->value('is_local')) {
            $this->error = 'لا تُحذف العملة المحلية.';

            return;
        }
        parent::delete();
    }

    public function render()
    {
        return view('livewire.cards.simple', [
            'title' => lbl('currency._title'),
            'fields' => [
                ['id', 'number'], ['name', 'text'], ['name_plural', 'text'], ['symbol', 'text'],
                ['part_name', 'text'], ['part_plural', 'text'], ['rate', 'number', '0.000001'], ['decimals', 'number'],
                ['is_local', 'checkbox'],
            ],
            'prefix' => 'currency',
        ]);
    }
}
