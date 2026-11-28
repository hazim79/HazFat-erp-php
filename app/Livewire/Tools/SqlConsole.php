<?php

namespace App\Livewire\Tools;

use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * تنفيذ أوامر SQL على قاعدة السنة المفتوحة: لمدير النظام فقط، وللقراءة افتراضياً (في معاملة للقراءة فقط).
 * التعديل يحتاج تفعيلاً صريحاً، ويُنفَّذ أمراً واحداً في معاملة.
 */
#[Title('تنفيذ أوامر SQL')]
class SqlConsole extends Component
{
    private const LIMIT = 1000;

    public string $sql = '';

    public bool $allowWrite = false;

    public array $columns = [];

    public array $rows = [];

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->is_system_admin, 403, 'هذه الشاشة لمدير النظام.');
    }

    public function execute(): void
    {
        abort_unless(auth()->user()->is_system_admin, 403);
        $this->reset('columns', 'rows', 'message', 'error');
        $sql = trim(rtrim(trim($this->sql), ';'));
        if ($sql === '') {
            return;
        }
        if (str_contains($sql, ';')) {
            $this->error = 'أمر واحد فقط في كل مرة.';

            return;
        }
        $reading = (bool) preg_match('/^\s*(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH)\b/i', $sql);
        if (! $reading && ! $this->allowWrite) {
            $this->error = 'الشاشة للقراءة فقط (SELECT, SHOW, DESCRIBE). فعّل "السماح بالتعديل" لتنفيذ أوامر التعديل.';

            return;
        }
        if (preg_match('/\b(DROP\s+DATABASE|CREATE\s+DATABASE|GRANT|REVOKE|CREATE\s+USER|INTO\s+OUTFILE|INTO\s+DUMPFILE|LOAD\s+DATA|USE)\b/i', $sql)) {
            $this->error = 'هذا الأمر غير مسموح من البرنامج.';

            return;
        }

        $db = DB::connection(CompanyDatabase::CONNECTION);
        try {
            if ($reading) {
                $db->statement('SET TRANSACTION READ ONLY');
                $db->beginTransaction();
                try {
                    $result = $db->select($sql);
                } finally {
                    $db->rollBack();
                }
                $this->columns = $result ? array_keys((array) $result[0]) : [];
                $this->rows = array_map(fn ($r) => array_values(array_map(fn ($v) => $v === null ? 'NULL' : (string) $v, (array) $r)), array_slice($result, 0, self::LIMIT));
                $this->message = count($result).' سطر'.(count($result) > self::LIMIT ? ' (يُعرض أول '.self::LIMIT.')' : '').'.';
            } else {
                $n = $db->transaction(fn () => $db->affectingStatement($sql));
                $this->message = "نُفّذ الأمر، وتأثر {$n} سطر. انتبه: التعديل المباشر لا يحدّث الأرصدة؛ نفّذ صيانة الملفات بعده.";
            }
        } catch (\Throwable $e) {
            $this->error = 'خطأ: '.$e->getMessage();
        }
    }

    public function render()
    {
        return view('livewire.tools.sql-console');
    }
}
