<?php

namespace App\Livewire\Cards;

use App\Models\Company\CompanyModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * سلوك البطاقات الموحّد كما في المرجع:
 * F5 حفظ ومتابعة · PgUp السابق · PgDn التالي · F8 حذف (بتأكيد) · F4 بحث · Esc خروج.
 * كل بطاقة تحدد نموذجها وحقولها وقواعد التحقق.
 */
abstract class CardComponent extends Component
{
    /** رقم السجل المفتوح، أو null لسجل جديد. لا يغيّره المتصفح: يُضبط بالتحميل فقط. */
    #[Locked]
    public ?int $recordId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $search = '';

    public ?string $message = null;

    public ?string $warning = null;

    public ?string $error = null;

    /** @return class-string<CompanyModel> */
    abstract protected function model(): string;

    /** @return array<string, mixed> قيم سجل جديد */
    abstract protected function defaults(): array;

    /** @return array<string, mixed> قواعد التحقق لحقول form.* */
    abstract protected function rules(): array;

    /** @return array<string, string> أسماء الحقول في رسائل الخطأ */
    protected function attributes(): array
    {
        return [];
    }

    /** يملأ النموذج من السجل. */
    protected function toForm(CompanyModel $record): array
    {
        return array_intersect_key($record->attributesToArray(), $this->defaults());
    }

    /** يحفظ النموذج في السجل (داخل معاملة). يمكن للبطاقة أن تحفظ جداولها الفرعية هنا. */
    protected function persist(CompanyModel $record, array $data): void
    {
        $record->fill($data);
        $record->save();
    }

    /** ترتيب التنقل بين السجلات. */
    protected function orderColumn(): string
    {
        return 'id';
    }

    protected function query(): Builder
    {
        return ($this->model())::query();
    }

    /** حقول البحث بالنص (F4). */
    protected function searchColumns(): array
    {
        return ['name'];
    }

    public function mount(?int $id = null): void
    {
        $first = $id ?? $this->query()->orderBy($this->orderColumn())->value('id');
        $first ? $this->load((int) $first) : $this->newRecord();
    }

    public function load(int $id): void
    {
        $record = $this->query()->find($id);
        if (! $record) {
            $this->error = "لا يوجد سجل بالرقم {$id}.";

            return;
        }
        $this->recordId = $record->getKey();
        // القيم الفارغة نصاً فارغاً حتى تختار القوائم المنسدلة الخيار "—" (وتعود null عند الحفظ)
        $this->form = array_map(fn ($v) => $v ?? '', array_merge($this->defaults(), $this->toForm($record)));
        $this->afterLoad($record);
        $this->resetErrorBag();
        $this->warning = null;
        $this->error = null;
    }

    protected function afterLoad(CompanyModel $record): void {}

    public function newRecord(): void
    {
        $this->recordId = null;
        $this->form = array_map(fn ($v) => $v ?? '', $this->defaults());
        $this->resetErrorBag();
        $this->warning = null;
        $this->error = null;
    }

    public function previous(): void
    {
        $this->step('<', 'desc');
    }

    public function next(): void
    {
        $this->step('>', 'asc');
    }

    private function step(string $op, string $dir): void
    {
        $col = $this->orderColumn();
        $q = $this->query()->orderBy($col, $dir);
        if ($this->recordId) {
            $current = $this->query()->whereKey($this->recordId)->value($col);
            $q->where($col, $op, $current);
        }
        $id = $q->value('id');
        $this->message = null;
        $id ? $this->load((int) $id) : ($this->error = $op === '<' ? 'هذا أول سجل.' : 'هذا آخر سجل.');
    }

    /** F5: حفظ ومتابعة (ينتقل لسجل جديد بعد الحفظ، كما في المرجع). */
    public function save(): void
    {
        $this->message = $this->error = null;
        $data = $this->validate($this->rules(), [], $this->attributes())['form'] ?? [];
        $data = self::emptyToNull($data);

        $model = $this->model();
        // ضمن سجلات الشاشة فقط (مثلاً قيود نوعها في شاشة القيود)
        $record = $this->recordId ? $this->query()->findOrFail($this->recordId) : new $model;

        try {
            DB::connection('company')->transaction(fn () => $this->persist($record, $data));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->warning = method_exists($record, 'prefixWarning') ? $record->prefixWarning() : null;
        $this->message = 'تم الحفظ: '.$this->savedLabel($record);
        $this->newRecord();
        $this->afterSave($record);
    }

    protected function afterSave(CompanyModel $record): void {}

    /** وصف السجل في رسائل الحفظ والحذف. */
    protected function savedLabel(CompanyModel $record): string
    {
        return trim($record->getKey().' '.($record->name ?? ''));
    }

    /** الاختيار الفارغ يصل نصاً فارغاً؛ يُحفظ null. */
    protected static function emptyToNull(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::emptyToNull($value);
            } elseif (is_string($value) && trim($value) === '') {
                $data[$key] = null;
            }
        }

        return $data;
    }

    /** F8: حذف بعد التأكيد (التأكيد في الواجهة عبر wire:confirm). */
    public function delete(): void
    {
        if (! $this->recordId) {
            return;
        }
        $record = $this->query()->findOrFail($this->recordId);
        if (method_exists($record, 'deletionBlocker') && ($reason = $record->deletionBlocker())) {
            $this->error = $reason;

            return;
        }

        $label = $this->savedLabel($record);
        try {
            DB::connection('company')->transaction(fn () => $this->destroy($record));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->message = 'تم الحذف: '.$label;
        $this->mount();
    }

    protected function destroy(CompanyModel $record): void
    {
        $record->delete();
    }

    /** F4: البحث برقم السجل أو جزء من الاسم. */
    public function find(): void
    {
        $term = trim($this->search);
        if ($term === '') {
            return;
        }
        $q = $this->query();
        if (ctype_digit($term)) {
            $id = $q->whereKey((int) $term)->value('id');
        } else {
            $id = $q->where(function ($w) use ($term) {
                foreach ($this->searchColumns() as $col) {
                    $w->orWhere($col, 'like', '%'.$term.'%');
                }
            })->orderBy($this->orderColumn())->value('id');
        }
        $id ? $this->load((int) $id) : ($this->error = "لا توجد نتيجة لـ: {$term}");
    }
}
