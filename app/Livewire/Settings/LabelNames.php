<?php

namespace App\Livewire\Settings;

use App\Support\Labels;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

/** تصميم مصطلحات البرنامج (LabelName في المرجع): المصطلح الأصلي والتسمية الجديدة. */
#[Title('تصميم مصطلحات البرنامج')]
class LabelNames extends Component
{
    /** @var array<string, string|null> مفتاح المصطلح (بالنقطة → __) => التسمية الجديدة */
    public array $custom = [];

    public string $filter = '';

    public ?string $message = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermission('settings.labels'), 403);
        $overrides = DB::table('label_overrides')->pluck('custom_ar', 'key')->all();
        foreach (array_keys(Arr::dot(config('hazfat_labels'))) as $key) {
            $this->custom[str_replace('.', '__', $key)] = $overrides[$key] ?? null;
        }
    }

    public function save(): void
    {
        $this->validate(['custom.*' => 'nullable|string|max:150'], [], ['custom.*' => 'التسمية الجديدة']);
        $valid = array_keys(Arr::dot(config('hazfat_labels')));

        DB::transaction(function () use ($valid) {
            foreach ($this->custom as $safeKey => $value) {
                $key = str_replace('__', '.', $safeKey);
                if (! in_array($key, $valid, true)) {
                    continue;
                }
                $value = trim((string) $value);
                $value === ''
                    ? DB::table('label_overrides')->where('key', $key)->delete()
                    : DB::table('label_overrides')->updateOrInsert(['key' => $key], ['custom_ar' => $value]);
            }
        });
        Labels::flush();
        $this->message = 'تم حفظ المصطلحات. تظهر التسميات الجديدة في كل الشركات.';
    }

    public function render()
    {
        $groups = [];
        foreach (Arr::dot(config('hazfat_labels')) as $key => $default) {
            if ($this->filter !== '' && ! str_contains($default, $this->filter) && ! str_contains((string) ($this->custom[str_replace('.', '__', $key)] ?? ''), $this->filter)) {
                continue;
            }
            [$group] = explode('.', $key, 2);
            $groups[config("hazfat_labels.{$group}._title", $group)][] = ['key' => str_replace('.', '__', $key), 'default' => $default];
        }

        return view('livewire.settings.label-names', ['groups' => $groups]);
    }
}
