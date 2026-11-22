<?php

namespace App\Livewire\Tools;

use App\Livewire\Entries\JournalScreen;
use App\Models\Company\Store;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use App\Support\Transfer\BranchTransfer;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/** نقل حركة من والى فرع شركة آخر: تصدير الحركات إلى ملف، واستيراد ملف فرع آخر. */
#[Title('نقل حركة من والى فرع شركة آخر')]
class Transfer extends Component
{
    use WithFileUploads;

    public string $tab = 'out';

    public array $out = ['from' => null, 'to' => null, 'invoices' => true, 'journals' => true, 'opening' => false, 'only_new' => true, 'store_id' => null];

    public $upload = null;

    public bool $createCards = true;

    public ?array $preview = null;

    public ?array $result = null;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->out['from'] = app(CurrentCompany::class)->year->start_date->toDateString();
        $this->out['to'] = JournalScreen::defaultDate();
    }

    public function export(): void
    {
        abort_unless(auth()->user()->hasPermission('tools.transfer'), 403);
        $this->reset('message', 'error');
        try {
            $o = $this->out;
            foreach (['invoices', 'journals', 'opening', 'only_new'] as $k) {
                $o[$k] = (bool) $o[$k];
            }
            $o['store_id'] = $o['store_id'] ? (int) $o['store_id'] : null;
            $r = BranchTransfer::export($o);
            $this->message = "صُدِّرت {$r['invoices']} فاتورة و{$r['journals']} قيداً و{$r['papers']} سند دين و{$r['settles']} تسديداً إلى الملف {$r['file']}. نزّله من الجدول أدناه وانقله إلى الفرع الآخر.";
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedUpload(): void
    {
        $this->reset('preview', 'result', 'message', 'error');
        $this->validate(['upload' => 'file|max:65536'], [], ['upload' => 'الملف']);
        try {
            $this->preview = BranchTransfer::preview(BranchTransfer::read($this->upload->getRealPath()));
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function import(): void
    {
        abort_unless(auth()->user()->hasPermission('tools.transfer'), 403);
        $this->reset('result', 'message', 'error');
        if (! $this->upload) {
            $this->error = 'اختر ملف النقل.';

            return;
        }
        @set_time_limit(0);
        try {
            $data = BranchTransfer::read($this->upload->getRealPath());
            $this->result = BranchTransfer::import($data, $this->upload->getClientOriginalName(), $this->createCards);
            $this->preview = BranchTransfer::preview($data);
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render()
    {
        return view('livewire.tools.transfer', [
            'stores' => Store::orderBy('id')->pluck('name', 'id'),
            'log' => DB::connection(CompanyDatabase::CONNECTION)->table('transfer_log')->orderByDesc('id')->limit(30)->get(),
        ]);
    }
}
