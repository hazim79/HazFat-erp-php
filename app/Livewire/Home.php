<?php

namespace App\Livewire;

use App\Models\Company\Setting;
use App\Support\Menu;
use Livewire\Attributes\Title;
use Livewire\Component;

/** الشاشة الرئيسية: أزرار سطح المكتب (يختارها المستخدم في الثوابت العامة) والشاشة الافتتاحية. */
#[Title('الشاشة الرئيسية')]
class Home extends Component
{
    public function render()
    {
        $index = Menu::byPermission(Menu::for(auth()->user()));
        $shortcuts = collect(Setting::get('desktop_shortcuts', []))
            ->map(fn ($key) => $index[$key] ?? null)
            ->filter()->values();

        return view('livewire.home', ['shortcuts' => $shortcuts]);
    }
}
