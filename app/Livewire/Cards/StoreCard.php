<?php

namespace App\Livewire\Cards;

use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** بطاقة مستودع (StoreCard في المرجع). */
#[Title('فتح وتعديل بطاقة مستودع')]
class StoreCard extends CardComponent
{
    protected function model(): string
    {
        return Store::class;
    }

    protected function defaults(): array
    {
        return ['id' => ((int) Store::max('id')) + 1, 'name' => '', 'keeper_name' => null, 'salesman_account_id' => null, 'notes' => null];
    }

    protected function rules(): array
    {
        return [
            'form.id' => ['required', 'integer', 'min:1', 'max:65000', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.stores', 'id')],
            'form.name' => 'required|string|max:100',
            'form.keeper_name' => 'nullable|string|max:100',
            'form.salesman_account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.notes' => 'nullable|string|max:255',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.store'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('store.'.$k)])->all();
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            unset($data['id']);
        }
        $record->fill($data)->save();
    }

    public function delete(): void
    {
        $qty = (float) DB::connection('company')->table('item_stock')->where('store_id', $this->recordId)->sum('qty');
        if ($qty !== 0.0) {
            $this->error = 'لا يُحذف مستودع فيه رصيد مواد.';

            return;
        }
        if (Store::count() === 1) {
            $this->error = 'لا بد من مستودع واحد على الأقل.';

            return;
        }
        parent::delete();
    }

    public function render()
    {
        return view('livewire.cards.simple', [
            'title' => lbl('store._title'),
            'fields' => [
                ['id', 'number'], ['name', 'text'], ['keeper_name', 'text'],
                ['salesman_account_id', 'select', Account::where('is_group', false)->orderBy('tree_code')->get(['id', 'name'])->mapWithKeys(fn ($a) => [$a->id => $a->id.' '.$a->name])->all()],
                ['notes', 'text'],
            ],
            'prefix' => 'store',
        ]);
    }
}
