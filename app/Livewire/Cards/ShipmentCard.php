<?php

namespace App\Livewire\Cards;

use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\Shipment;
use App\Livewire\Entries\JournalScreen;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;

/** إيصال شحن (DHL في النظام المرجعي). */
#[Title('ادخال و تعديل ايصالات الشحن')]
class ShipmentCard extends CardComponent
{
    protected function model(): string
    {
        return Shipment::class;
    }

    protected function searchColumns(): array
    {
        return ['receiver', 'sender', 'tracking_no', 'receiver_phone'];
    }

    protected function defaults(): array
    {
        return [
            'id' => ((int) Shipment::max('id')) + 1, 'date' => JournalScreen::defaultDate(), 'invoice_id' => null, 'account_id' => null,
            'sender' => null, 'receiver' => null, 'receiver_phone' => null, 'address' => null, 'carrier' => null, 'tracking_no' => null,
            'pieces' => 1, 'weight' => null, 'cost' => 0, 'status' => 0, 'delivered_at' => null, 'notes' => null,
        ];
    }

    protected function toForm(CompanyModel $record): array
    {
        $data = parent::toForm($record);
        $data['date'] = $record->date?->toDateString();
        $data['delivered_at'] = $record->delivered_at?->toDateString();

        return $data;
    }

    protected function rules(): array
    {
        return [
            'form.id' => ['required', 'integer', 'min:1', $this->recordId ? Rule::in([$this->recordId]) : Rule::unique('company.shipments', 'id')],
            'form.date' => 'required|date',
            'form.invoice_id' => 'nullable|integer|exists:company.invoices,id',
            'form.account_id' => 'nullable|integer|exists:company.accounts,id',
            'form.sender' => 'nullable|string|max:150', 'form.receiver' => 'required|string|max:150',
            'form.receiver_phone' => 'nullable|string|max:30', 'form.address' => 'nullable|string|max:255',
            'form.carrier' => 'nullable|string|max:100', 'form.tracking_no' => 'nullable|string|max:60',
            'form.pieces' => 'required|integer|min:1', 'form.weight' => 'nullable|numeric|min:0',
            'form.cost' => 'nullable|numeric|min:0', 'form.status' => 'required|integer|in:0,1,2',
            'form.delivered_at' => 'nullable|date', 'form.notes' => 'nullable|string|max:255',
        ];
    }

    protected function attributes(): array
    {
        return collect(config('hazfat_labels.shipment'))->mapWithKeys(fn ($v, $k) => ['form.'.$k => lbl('shipment.'.$k)])->all();
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        if ($record->exists) {
            unset($data['id']);
        }
        $data['cost'] = $data['cost'] ?? 0;
        $record->fill($data)->save();
    }

    protected function savedLabel(CompanyModel $record): string
    {
        return $record->getKey().' '.$record->receiver;
    }

    public function render()
    {
        return view('livewire.cards.simple', [
            'title' => lbl('shipment._title'),
            'fields' => [
                ['id', 'number'], ['date', 'date'], ['invoice_id', 'number'],
                ['account_id', 'select', Account::where('is_group', false)->orderBy('tree_code')->get(['id', 'name'])->mapWithKeys(fn ($a) => [$a->id => $a->id.' '.$a->name])->all()],
                ['sender', 'text'], ['receiver', 'text'], ['receiver_phone', 'text'], ['address', 'text'],
                ['carrier', 'text'], ['tracking_no', 'text'], ['pieces', 'number', '1'], ['weight', 'number'],
                ['cost', 'number'], ['status', 'select', Shipment::STATUSES, false], ['delivered_at', 'date'], ['notes', 'text'],
            ],
            'prefix' => 'shipment',
        ]);
    }
}
