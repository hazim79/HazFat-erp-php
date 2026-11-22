<?php

namespace App\Livewire\Pos;

use App\Models\Company\PosShift;
use App\Models\Company\PosTerminal;
use App\Models\User;
use App\Support\Pos\PosService;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** الورديات: فتح الصندوق بالنقد الافتتاحي، وإغلاقه بمطابقة النقد المعدود، وتقرير الوردية. */
#[Layout('layouts.pos')]
#[Title('الورديات')]
class Shifts extends Component
{
    public string $terminalId = '';

    public string $openingCash = '0';

    public string $countedCash = '';

    public string $notes = '';

    public ?string $error = null;

    public ?string $message = null;

    public function mount(): void
    {
        $this->terminalId = (string) (PosTerminal::where('is_active', true)->orderBy('id')->value('id') ?? '');
    }

    private function myShift(): ?PosShift
    {
        return PosShift::where('user_id', Auth::id())->whereNull('closed_at')->latest('id')->first();
    }

    public function open(): void
    {
        $this->error = null;
        $terminal = PosTerminal::where('is_active', true)->find((int) $this->terminalId);
        if (! $terminal) {
            $this->error = 'اختر نقطة البيع.';

            return;
        }
        try {
            PosService::openShift($terminal, Auth::id(), (float) ($this->openingCash ?: 0));
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->redirectRoute('pos.cashier', navigate: false);
    }

    public function close(): void
    {
        $this->error = null;
        $shift = $this->myShift();
        if (! $shift || $this->countedCash === '' || ! is_numeric($this->countedCash)) {
            $this->error = 'أدخل النقد المعدود في الدرج.';

            return;
        }
        try {
            $shift = PosService::closeShift($shift, (float) $this->countedCash, $this->notes ?: null);
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->message = 'أُغلقت الوردية رقم '.$shift->id.((float) $shift->difference != 0.0
            ? ' — '.((float) $shift->difference < 0 ? 'عجز ' : 'زيادة ').\App\Support\Format::plain(abs((float) $shift->difference)) : ' بلا فرق.');
        $this->dispatch('pos-print', url: route('print.shift', ['id' => $shift->id]));
        $this->reset(['countedCash', 'notes']);
    }

    public function render()
    {
        $shift = $this->myShift();

        return view('livewire.pos.shifts', [
            'shift' => $shift,
            'summary' => $shift ? PosService::summary($shift) : null,
            'terminals' => PosTerminal::where('is_active', true)->orderBy('id')->pluck('name', 'id'),
            'recent' => PosShift::latest('id')->limit(15)->get(),
            'users' => User::pluck('name', 'id'),
            'terminalNames' => PosTerminal::pluck('name', 'id'),
        ]);
    }
}
