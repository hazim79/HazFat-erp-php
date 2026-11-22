<?php

namespace App\Livewire\Pos;

use App\Livewire\Cards\CardComponent;
use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\LoyaltyCard;
use App\Models\Company\LoyaltyTransaction;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** بطاقات الولاء: رقم البطاقة، وصاحبها، وهاتفه، وحسابه، ونقاطه وحركاتها. */
#[Title('بطاقات الولاء')]
class LoyaltyCards extends CardComponent
{
    protected function model(): string
    {
        return LoyaltyCard::class;
    }

    protected function searchColumns(): array
    {
        return ['name', 'card_no', 'phone'];
    }

    protected function defaults(): array
    {
        return ['card_no' => '', 'name' => '', 'phone' => null, 'account_id' => null, 'is_active' => true];
    }

    protected function rules(): array
    {
        return [
            'form.card_no' => ['required', 'string', 'max:40', Rule::unique('company.loyalty_cards', 'card_no')->ignore($this->recordId)],
            'form.name' => 'required|string|max:100',
            'form.phone' => 'nullable|string|max:30',
            'form.account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.is_active' => 'boolean',
        ];
    }

    protected function attributes(): array
    {
        return ['form.card_no' => 'رقم البطاقة', 'form.name' => 'الاسم'];
    }

    protected function destroy(CompanyModel $record): void
    {
        if (LoyaltyTransaction::where('card_id', $record->getKey())->exists()) {
            throw new \InvalidArgumentException('لا تُحذف بطاقة لها حركات نقاط؛ أوقفها بدلاً من ذلك.');
        }
        $record->delete();
    }

    public function render()
    {
        $card = $this->recordId ? LoyaltyCard::find($this->recordId) : null;

        return view('livewire.pos.loyalty-cards', [
            'card' => $card,
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'history' => $card ? LoyaltyTransaction::where('card_id', $card->id)->latest('id')->limit(20)->get() : collect(),
        ]);
    }
}
