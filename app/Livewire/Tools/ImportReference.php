<?php

namespace App\Livewire\Tools;

use App\Models\Company\Account;
use App\Support\CurrentCompany;
use App\Support\Import\ReferenceImport;
use Illuminate\Support\Facades\File;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * الاستيراد من النظام المرجعي: يُقرأ ملف القاعدة (.mdf) مباشرة، ويُنقل منه الدليل والمواد والأرصدة إلى السنة المفتوحة.
 * الملف إما مرفوع من المتصفح، أو منسوخ إلى مجلد import على الخادم (للملفات الكبيرة).
 */
#[Title('الاستيراد من النظام المرجعي')]
class ImportReference extends Component
{
    use WithFileUploads;

    public $upload = null;

    public ?string $serverFile = null;

    public array $o = ['chart' => true, 'items' => true, 'balances' => true, 'stock' => true, 'retained_account_id' => null, 'price_basis' => 'MPrice'];

    public ?array $summary = null;

    public ?array $result = null;

    public string $confirm = '';

    public ?string $error = null;

    public static function folder(): string
    {
        return storage_path('app/import');
    }

    public function mount(): void
    {
        File::ensureDirectoryExists(self::folder());
        $this->o['retained_account_id'] = \App\Models\Company\Setting::get('retained_earnings_account_id');
    }

    private function path(): ?string
    {
        if ($this->upload) {
            return $this->upload->getRealPath();
        }
        if ($this->serverFile && preg_match('/^[\w\-. ]+\.mdf$/iu', $this->serverFile)) {
            $p = self::folder().'/'.$this->serverFile;

            return is_file($p) ? $p : null;
        }

        return null;
    }

    public function updatedUpload(): void
    {
        $this->validate(['upload' => 'file|max:65536'], [], ['upload' => 'الملف']);
        $this->serverFile = null;
        $this->inspect();
    }

    public function updatedServerFile(): void
    {
        $this->upload = null;
        $this->inspect();
    }

    public function inspect(): void
    {
        $this->reset('summary', 'result', 'error');
        if (! $path = $this->path()) {
            return;
        }
        try {
            $this->summary = ReferenceImport::fromFile($path)->summary();
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function run(): void
    {
        abort_unless(auth()->user()->hasPermission('tools.import'), 403);
        $this->reset('result', 'error');
        $db = app(CurrentCompany::class)->year->db_name;
        if (trim($this->confirm) !== $db) {
            $this->error = "اكتب اسم القاعدة {$db} للتأكيد.";

            return;
        }
        if (! $path = $this->path()) {
            $this->error = 'اختر ملف القاعدة.';

            return;
        }
        @set_time_limit(0);
        try {
            $o = $this->o;
            foreach (['chart', 'items', 'balances', 'stock'] as $k) {
                $o[$k] = (bool) $o[$k];
            }
            $o['retained_account_id'] = $o['retained_account_id'] ? (int) $o['retained_account_id'] : null;
            $this->result = ReferenceImport::fromFile($path)->run($o);
            $this->confirm = '';
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        $files = collect(File::glob(self::folder().'/*.[mM][dD][fF]'))->map(fn ($f) => basename($f))->values();

        return view('livewire.tools.import-reference', [
            'files' => $files,
            'bases' => ReferenceImport::PRICE_BASES,
            'db' => app(CurrentCompany::class)->year->db_name,
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
        ]);
    }
}
