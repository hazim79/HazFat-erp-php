<?php

namespace App\Livewire\Cards;

use App\Models\Company\CompanyModel;
use App\Models\Company\Contact;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** الأرشيف ودفتر الهاتف (PhonBook في المرجع)، مع 24 معلومة حرة. */
#[Title('ادخال وتعديل معلومات الأرشيف')]
class ContactCard extends CardComponent
{
    public const FIELDS = 24;

    private const COLUMNS = [
        'name', 'company_manager', 'sales_manager', 'account_id', 'item_id', 'phone1', 'phone2', 'phone3', 'phone4',
        'po_box', 'email', 'address', 'first_name', 'last_name', 'father_name', 'mother_name', 'birth',
        'national_id', 'id_card_no', 'id_issue_date', 'notes',
    ];

    protected function model(): string
    {
        return Contact::class;
    }

    protected function searchColumns(): array
    {
        return ['name', 'phone1', 'phone2', 'company_manager', 'email'];
    }

    protected function defaults(): array
    {
        return ['id' => ((int) Contact::max('id')) + 1] + array_fill_keys(self::COLUMNS, null)
            + ['fields' => array_fill(0, self::FIELDS, null)];
    }

    protected function toForm(CompanyModel $record): array
    {
        $data = parent::toForm($record);
        $data['fields'] = array_pad(array_values((array) $record->fields), self::FIELDS, null);

        return $data;
    }

    protected function rules(): array
    {
        $rules = [
            'form.id' => ['required', 'integer', 'min:1', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.contacts', 'id')],
            'form.name' => 'required|string|max:150',
            'form.account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.item_id' => 'nullable|integer|exists:company.items,id',
            'form.email' => 'nullable|email|max:100',
            'form.address' => 'nullable|string|max:255',
            'form.notes' => 'nullable|string|max:255',
            'form.birth' => 'nullable|string|max:100',
            'form.fields' => 'array|size:'.self::FIELDS,
            'form.fields.*' => 'nullable|string|max:100',
        ];
        foreach (['company_manager', 'sales_manager', 'first_name', 'last_name', 'father_name', 'mother_name'] as $c) {
            $rules['form.'.$c] = 'nullable|string|max:100';
        }
        foreach (['phone1', 'phone2', 'phone3', 'phone4', 'po_box', 'national_id', 'id_card_no', 'id_issue_date'] as $c) {
            $rules['form.'.$c] = 'nullable|string|max:30';
        }

        return $rules;
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            unset($data['id']);
        }
        $record->fill($data)->save();
    }

    public function render()
    {
        return view('livewire.cards.contact');
    }
}
