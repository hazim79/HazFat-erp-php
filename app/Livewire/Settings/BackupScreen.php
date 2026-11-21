<?php

namespace App\Livewire\Settings;

use App\Models\CompanyYear;
use App\Support\Backup;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use Livewire\Attributes\Title;
use Livewire\Component;

/** النسخ الاحتياطي واسترجاع البيانات للشركة والسنة المفتوحتين. */
#[Title('النسخ الاحتياطي')]
class BackupScreen extends Component
{
    public string $externalPath = '';

    public ?string $restoreFile = null;

    public string $confirmName = '';

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->externalPath = (string) $this->year()->external_backup_path;
    }

    private function year(): CompanyYear
    {
        return app(CurrentCompany::class)->year;
    }

    public function saveExternalPath(): void
    {
        abort_unless(auth()->user()->is_system_admin, 403, 'موقع النسخ الخارجي يحدده مدير النظام.');
        $this->validate(['externalPath' => 'nullable|string|max:255'], [], ['externalPath' => 'موقع النسخ الخارجي']);
        $this->year()->update(['external_backup_path' => $this->externalPath ?: null]);
        $this->message = 'تم حفظ موقع النسخ الخارجي.';
        $this->error = null;
    }

    public function backup(Backup $backup): void
    {
        abort_unless(auth()->user()->hasPermission('settings.backup'), 403);
        $this->reset('message', 'error');
        try {
            $file = $backup->create($this->year());
            $this->message = "تم النسخ الاحتياطي: {$file}";
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function restore(Backup $backup, CompanyDatabase $databases): void
    {
        abort_unless(auth()->user()->hasPermission('settings.restore'), 403);
        $this->reset('message', 'error');
        $year = $this->year();

        if (! $this->restoreFile || $this->confirmName !== $year->db_name) {
            $this->error = 'اختر النسخة واكتب اسم قاعدة البيانات للتأكيد.';

            return;
        }

        try {
            $backup->restore($year, $this->restoreFile);
            $databases->connect($year->db_name);
            $this->message = "تم استرجاع البيانات من النسخة {$this->restoreFile}.";
            $this->reset('restoreFile', 'confirmName');
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render(Backup $backup)
    {
        return view('livewire.settings.backup', [
            'year' => $this->year(),
            'files' => $backup->list($this->year()),
        ]);
    }
}
