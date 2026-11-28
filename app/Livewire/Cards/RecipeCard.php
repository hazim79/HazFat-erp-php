<?php

namespace App\Livewire\Cards;

use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\CostCenter;
use App\Models\Company\Item;
use App\Models\Company\ItemUnit;
use App\Models\Company\Recipe;
use App\Models\Company\RecipeLine;
use App\Models\Company\Store;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Title;

/**
 * نموذج التصنيع (FactH/Fact): المواد الداخلة والناتجة بكمياتها، والمصاريف الإضافية.
 * تُحمَّل في عملية التصنيع (فاتورة من النوع 8) بمضاعف.
 */
#[Title('ادخال وتعديل نموذج تصنيع')]
class RecipeCard extends CardComponent
{
    public array $lines = [];

    public array $costs = [];

    protected function model(): string
    {
        return Recipe::class;
    }

    protected function defaults(): array
    {
        return ['id' => ((int) Recipe::max('id')) + 1, 'name' => '', 'account_id' => null, 'cost_center_id' => null,
            'store_id' => null, 'shelf_life_days' => null, 'notes' => null];
    }

    protected function rules(): array
    {
        return [
            'form.id' => ['required', 'integer', 'min:1', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.recipes', 'id')],
            'form.name' => 'required|string|max:150',
            'form.account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.cost_center_id' => 'nullable|integer|exists:company.cost_centers,id',
            'form.store_id' => 'nullable|integer|exists:company.stores,id',
            'form.shelf_life_days' => 'nullable|integer|min:0',
            'form.notes' => 'nullable|string|max:255',
            'lines.*.qty' => 'nullable|numeric|min:0',
            'costs.*.amount' => 'nullable|numeric|min:0',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.recipe'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('recipe.'.$k)])->all();
    }

    public function newRecord(): void
    {
        parent::newRecord();
        $this->lines = [];
        $this->costs = [];
        $this->pad();
    }

    protected function afterLoad(CompanyModel $record): void
    {
        /** @var Recipe $record */
        $this->lines = $record->lines->map(fn ($l) => ['item_id' => (string) $l->item_id, 'unit_no' => $l->unit_no,
            'direction' => $l->direction, 'qty' => (float) $l->qty])->all();
        $this->costs = $record->costs->map(fn ($c) => ['account_id' => (string) $c->account_id, 'amount' => (float) $c->amount,
            'notes' => (string) $c->notes])->all();
        $this->pad();
    }

    private function pad(): void
    {
        $filled = count(array_filter($this->lines, fn ($l) => $l['item_id'] !== '' && $l['item_id'] !== null));
        while (count($this->lines) < max(4, $filled + 1)) {
            $this->lines[] = ['item_id' => '', 'unit_no' => 1, 'direction' => 0, 'qty' => ''];
        }
        $filled = count(array_filter($this->costs, fn ($c) => (float) ($c['amount'] ?: 0) > 0));
        while (count($this->costs) < max(2, $filled + 1)) {
            $this->costs[] = ['account_id' => '', 'amount' => '', 'notes' => ''];
        }
    }

    public function updatedLines(): void
    {
        $this->pad();
    }

    public function updatedCosts(): void
    {
        $this->pad();
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        /** @var Recipe $record */
        $lines = array_values(array_filter($this->lines, fn ($l) => $l['item_id'] !== '' && $l['item_id'] !== null));
        foreach ($lines as $i => $l) {
            if (! Item::whereKey((int) $l['item_id'])->exists() || (float) ($l['qty'] ?: 0) <= 0) {
                throw new InvalidArgumentException('السطر '.($i + 1).': المادة والكمية مطلوبتان.');
            }
        }
        $dirs = array_map(fn ($l) => (int) $l['direction'], $lines);
        if (! in_array(0, $dirs, true) || ! in_array(1, $dirs, true)) {
            throw new InvalidArgumentException('النموذج يحتاج مادة داخلة ومادة ناتجة على الأقل.');
        }
        if ($record->exists) {
            unset($data['id']);
        }
        $record->fill($data)->save();
        foreach ($record->lines()->get() as $old) {
            $old->delete();
        }
        foreach ($record->costs()->get() as $old) {
            $old->delete();
        }
        foreach ($lines as $i => $l) {
            $record->lines()->create(['line_no' => $i + 1, 'item_id' => (int) $l['item_id'], 'unit_no' => (int) ($l['unit_no'] ?: 1),
                'direction' => (int) $l['direction'], 'qty' => (float) $l['qty']]);
        }
        $n = 0;
        foreach ($this->costs as $c) {
            if ((float) ($c['amount'] ?: 0) > 0) {
                $record->costs()->create(['line_no' => ++$n, 'account_id' => $c['account_id'] ?: null,
                    'amount' => (float) $c['amount'], 'notes' => $c['notes'] ?: null]);
            }
        }
    }

    protected function destroy(CompanyModel $record): void
    {
        /** @var Recipe $record */
        foreach ($record->lines()->get() as $l) {
            $l->delete();
        }
        foreach ($record->costs()->get() as $c) {
            $c->delete();
        }
        $record->delete();
    }

    public function render()
    {
        $ids = array_filter(array_map(fn ($l) => (int) $l['item_id'], $this->lines));

        return view('livewire.cards.recipe', [
            'itemNames' => Item::orderBy('id')->pluck('name', 'id'),
            'units' => ItemUnit::whereIn('item_id', $ids)->orderBy('unit_no')->get()->groupBy('item_id'),
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'costCenters' => CostCenter::orderBy('id')->get(['id', 'name']),
            'stores' => Store::orderBy('id')->get(['id', 'name']),
            'directions' => RecipeLine::DIRECTIONS,
        ]);
    }
}
