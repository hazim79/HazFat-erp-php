<?php

namespace App\Livewire\Tools;

use App\Support\Tools\Maintenance as Tools;
use Livewire\Attributes\Title;
use Livewire\Component;

/** صيانة الملفات: إعادة البناء وفحص السلامة لقاعدة السنة المفتوحة. */
#[Title('صيانة الملفات')]
class Maintenance extends Component
{
    public ?string $date = null;

    /** @var list<string> */
    public array $log = [];

    public ?array $problems = null;

    public ?string $error = null;

    private const TASKS = ['balances', 'costs', 'trees', 'repost', 'repostDay', 'structure', 'all'];

    public function runTask(string $task): void
    {
        abort_unless(in_array($task, self::TASKS, true), 404);
        $this->error = null;
        @set_time_limit(0);
        try {
            $done = match ($task) {
                'balances' => [Tools::balances()],
                'costs' => [Tools::costs()],
                'trees' => [Tools::trees()],
                'repost' => [Tools::repost()],
                'repostDay' => $this->date ? [Tools::repost($this->date)] : throw new \InvalidArgumentException('اختر اليوم.'),
                'structure' => [Tools::structure()],
                'all' => [Tools::structure(), Tools::trees(), Tools::costs(), Tools::repost(), Tools::balances()],
            };
            foreach ($done as $line) {
                array_unshift($this->log, now()->format('H:i:s').' '.$line);
            }
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function check(): void
    {
        $this->problems = Tools::check();
    }

    public function render()
    {
        return view('livewire.tools.maintenance');
    }
}
