<?php

namespace App\Livewire\Cards;

use App\Livewire\Entries\JournalScreen;
use App\Models\Company\Account;
use App\Models\Company\Area;
use App\Models\Company\CompanyModel;
use App\Models\Company\SalesmanVisit;
use Livewire\Attributes\Title;

/** ادخال وتعديل زيارات المندوبين. اختيار الزبون يقترح مندوبه ومنطقته من بطاقته. */
#[Title('ادخال وتعديل زيارات المندوبين')]
class VisitCard extends CardComponent
{
    protected function model(): string
    {
        return SalesmanVisit::class;
    }

    protected function searchColumns(): array
    {
        return ['notes'];
    }

    public function mount(?int $id = null): void
    {
        $id ? $this->load($id) : $this->newRecord();
    }

    protected function defaults(): array
    {
        return [
            'date' => JournalScreen::defaultDate(), 'time_in' => now()->format('H:i'), 'time_out' => null,
            'salesman_account_id' => $this->form['salesman_account_id'] ?? null, 'account_id' => null, 'area_id' => null,
            'purpose' => 0, 'result' => 0, 'invoice_id' => null, 'collected' => 0, 'next_visit' => null, 'notes' => null,
        ];
    }

    protected function toForm(CompanyModel $record): array
    {
        /** @var SalesmanVisit $record */
        $data = parent::toForm($record);
        $data['date'] = $record->date?->toDateString();
        $data['next_visit'] = $record->next_visit?->toDateString();
        $data['time_in'] = $record->time_in ? substr($record->time_in, 0, 5) : null;
        $data['time_out'] = $record->time_out ? substr($record->time_out, 0, 5) : null;
        $data['collected'] = (float) $record->collected;

        return $data;
    }

    protected function rules(): array
    {
        return [
            'form.date' => 'required|date',
            'form.time_in' => 'nullable|date_format:H:i',
            'form.time_out' => 'nullable|date_format:H:i',
            'form.salesman_account_id' => 'required|integer|exists:company.accounts,id',
            'form.account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.area_id' => 'nullable|integer|exists:company.areas,id',
            'form.purpose' => 'required|integer|in:'.implode(',', array_keys(SalesmanVisit::PURPOSES)),
            'form.result' => 'required|integer|in:'.implode(',', array_keys(SalesmanVisit::RESULTS)),
            'form.invoice_id' => 'nullable|integer|exists:company.invoices,id',
            'form.collected' => 'nullable|numeric|min:0',
            'form.next_visit' => 'nullable|date',
            'form.notes' => 'nullable|string|max:255',
        ];
    }

    protected function attributes(): array
    {
        return ['form.salesman_account_id' => 'المندوب', 'form.account_id' => 'الزبون', 'form.date' => 'التاريخ', 'form.invoice_id' => 'رقم الفاتورة'];
    }

    public function updatedFormAccountId($value): void
    {
        $account = $value ? Account::find((int) $value) : null;
        if ($account) {
            $this->form['salesman_account_id'] = $account->salesman_account_id ?: $this->form['salesman_account_id'];
            $this->form['area_id'] = $account->area_id ?: $this->form['area_id'];
        }
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        $data['collected'] = $data['collected'] ?? 0;
        $record->fill($data)->save();
    }

    protected function savedLabel(CompanyModel $record): string
    {
        return 'زيارة رقم '.$record->getKey();
    }

    public function render()
    {
        return view('livewire.cards.visit', [
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'areas' => Area::orderBy('id')->pluck('name', 'id'),
        ]);
    }
}
