<?php

namespace App\Livewire\Pos;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** شاشة الزبون: تُفتح على الشاشة الثانية لنقطة البيع وتعرض المواد والمجموع آنياً. */
#[Layout('layouts.display')]
class CustomerDisplay extends Component
{
    public int $terminal = 1;

    public function mount(int $terminal): void
    {
        $this->terminal = $terminal;
    }

    public function render()
    {
        return view('livewire.pos.customer-display', [
            'data' => Cache::get('pos-display-'.DB::connection('company')->getDatabaseName().'-'.$this->terminal, ['lines' => [], 'net' => 0, 'count' => 0, 'return' => false]),
            'company' => app(\App\Support\CurrentCompany::class)->name(),
        ])->title('شاشة الزبون');
    }
}
