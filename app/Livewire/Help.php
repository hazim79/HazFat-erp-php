<?php

namespace App\Livewire;

use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/** دليل المستخدم داخل البرنامج (من docs/04-user-guide.md)، بفهرس للأقسام. */
#[Title('دليل المستخدم')]
class Help extends Component
{
    public static function guide(): array
    {
        $html = Str::markdown((string) file_get_contents(base_path('docs/04-user-guide.md')), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $toc = [];
        $n = 0;
        $html = preg_replace_callback('/<(h2|h3)>(.*?)<\/\1>/u', function ($m) use (&$toc, &$n) {
            $id = 'sec-'.(++$n);
            $toc[] = ['level' => $m[1], 'id' => $id, 'title' => strip_tags($m[2])];

            return "<{$m[1]} id=\"{$id}\">{$m[2]}</{$m[1]}>";
        }, $html);

        return [$html, $toc];
    }

    public function render()
    {
        [$html, $toc] = self::guide();

        return view('livewire.help', ['html' => $html, 'toc' => $toc]);
    }
}
