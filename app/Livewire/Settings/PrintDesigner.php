<?php

namespace App\Livewire\Settings;

use App\Models\Company\InvoiceType;
use App\Models\Company\PrintTemplate;
use App\Support\Printing\TemplateDefaults;
use App\Support\Printing\TemplateFields;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * مصمم الطباعة: ورقة بالمليمتر وعليها عناصر الفاتورة أو الإيصال، تُسحب بالفأرة وتُكبَّر من زاويتها،
 * أو تُضبط بالأرقام. التصميم الفعّال يُستخدم عند الطباعة بدل التصميم القياسي.
 */
#[Title('مصمم الطباعة')]
class PrintDesigner extends Component
{
    public ?int $templateId = null;

    public array $form = [];

    public array $elements = [];

    public ?int $selected = null;

    /** تكبير المصمم: بكسل لكل مليمتر (3.78 = الحجم الحقيقي). */
    public float $zoom = 3;

    public ?string $message = null;

    public ?string $error = null;

    public function mount(?int $id = null): void
    {
        $id ? $this->open($id) : $this->newTemplate('invoice');
    }

    public function open(int $id): void
    {
        $t = PrintTemplate::findOrFail($id);
        $this->templateId = $t->id;
        $this->form = ['name' => $t->name, 'doc_type' => $t->doc_type, 'invoice_type_id' => (string) ($t->invoice_type_id ?? ''),
            'width_mm' => $t->width_mm, 'height_mm' => $t->height_mm, 'is_active' => $t->is_active];
        $this->elements = $t->elements;
        $this->selected = null;
        $this->message = $this->error = null;
    }

    public function newTemplate(string $docType): void
    {
        $docType = array_key_exists($docType, PrintTemplate::DOC_TYPES) ? $docType : 'invoice';
        $default = TemplateDefaults::make($docType);
        $this->templateId = null;
        $this->form = ['name' => ($docType === 'voucher' ? 'إيصال' : 'فاتورة').' — تصميم جديد', 'doc_type' => $docType,
            'invoice_type_id' => '', 'width_mm' => $default['width'], 'height_mm' => $default['height'], 'is_active' => false];
        $this->elements = $default['elements'];
        $this->selected = null;
    }

    /** يعيد التصميم إلى تصميم البداية لنوع المستند. */
    public function resetElements(): void
    {
        $default = TemplateDefaults::make($this->form['doc_type']);
        $this->elements = $default['elements'];
        $this->form['width_mm'] = $default['width'];
        $this->form['height_mm'] = $default['height'];
        $this->selected = null;
    }

    public function select(?int $index): void
    {
        $this->selected = $index !== null && isset($this->elements[$index]) ? $index : null;
    }

    public function addElement(string $kind): void
    {
        $base = ['kind' => $kind, 'field' => '', 'text' => '', 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 7, 'size' => 11,
            'bold' => false, 'align' => 'right', 'border' => false];
        $base = match ($kind) {
            'field' => ['field' => array_key_first(TemplateFields::FIELDS[$this->form['doc_type']])] + $base,
            'text' => ['text' => 'نص'] + $base,
            'line' => ['h' => 0.5, 'w' => 80] + $base,
            'box' => ['w' => 60, 'h' => 20, 'border' => true] + $base,
            'table' => ['w' => 190, 'h' => 100, 'size' => 10, 'align' => 'center', 'border' => true, 'row_h' => 7, 'header' => true,
                'columns' => [['key' => 'item_name', 'title' => 'المادة', 'w' => 100], ['key' => 'qty', 'title' => 'الكمية', 'w' => 30],
                    ['key' => 'value', 'title' => 'القيمة', 'w' => 60]]] + $base,
            default => $base,
        };
        $this->elements[] = $base;
        $this->selected = array_key_last($this->elements);
    }

    public function removeSelected(): void
    {
        if ($this->selected !== null) {
            array_splice($this->elements, $this->selected, 1);
            $this->selected = null;
        }
    }

    public function duplicateSelected(): void
    {
        if ($this->selected !== null) {
            $copy = $this->elements[$this->selected];
            $copy['y'] = min((float) $this->form['height_mm'] - 5, (float) $copy['y'] + 8);
            $this->elements[] = $copy;
            $this->selected = array_key_last($this->elements);
        }
    }

    /** يُستدعى من السحب أو التكبير بالفأرة أو من أسهم لوحة المفاتيح (بالمليمتر). */
    public function moveElement(int $index, float $x, float $y, ?float $w = null, ?float $h = null): void
    {
        if (! isset($this->elements[$index])) {
            return;
        }
        $width = (float) $this->form['width_mm'];
        $height = (float) $this->form['height_mm'];
        $el = &$this->elements[$index];
        $el['w'] = round(max(1, min($width, $w ?? (float) $el['w'])) * 2) / 2;
        $el['h'] = round(max(0.5, min($height, $h ?? (float) $el['h'])) * 2) / 2;
        $el['x'] = round(max(0, min($width - $el['w'], $x)) * 2) / 2;
        $el['y'] = round(max(0, min($height - $el['h'], $y)) * 2) / 2;
        $this->selected = $index;
    }

    public function addColumn(): void
    {
        if ($this->selected !== null && ($this->elements[$this->selected]['kind'] ?? '') === 'table') {
            $this->elements[$this->selected]['columns'][] = ['key' => 'price', 'title' => 'السعر', 'w' => 25];
        }
    }

    public function removeColumn(int $c): void
    {
        if ($this->selected !== null) {
            array_splice($this->elements[$this->selected]['columns'], $c, 1);
        }
    }

    public function save(): void
    {
        $this->message = $this->error = null;
        $this->validate([
            'form.name' => 'required|string|max:100',
            'form.doc_type' => 'required|in:'.implode(',', array_keys(PrintTemplate::DOC_TYPES)),
            'form.invoice_type_id' => 'nullable|integer|exists:company.invoice_types,id',
            'form.width_mm' => 'required|numeric|min:40|max:500',
            'form.height_mm' => 'required|numeric|min:20|max:1000',
            'elements' => 'array|max:200',
            'elements.*.kind' => 'required|in:'.implode(',', array_keys(TemplateFields::KINDS)),
            'elements.*.x' => 'required|numeric|min:0', 'elements.*.y' => 'required|numeric|min:0',
            'elements.*.w' => 'required|numeric|min:0.5', 'elements.*.h' => 'required|numeric|min:0.5',
            'elements.*.size' => 'required|numeric|min:5|max:72',
            'elements.*.align' => 'required|in:right,center,left',
        ], [], ['form.name' => 'اسم التصميم', 'form.width_mm' => 'عرض الورقة', 'form.height_mm' => 'ارتفاع الورقة']);

        $elements = array_map(function ($e) {
            foreach (['x', 'y', 'w', 'h', 'size'] as $k) {
                $e[$k] = (float) $e[$k];
            }
            $e['bold'] = (bool) ($e['bold'] ?? false);
            $e['border'] = (bool) ($e['border'] ?? false);
            if ($e['kind'] === 'table') {
                $e['row_h'] = max(3, (float) ($e['row_h'] ?? 7));
                $e['header'] = (bool) ($e['header'] ?? true);
                $e['columns'] = array_values(array_map(fn ($c) => ['key' => $c['key'], 'title' => (string) $c['title'], 'w' => max(3, (float) $c['w'])], $e['columns'] ?? []));
            }

            return $e;
        }, $this->elements);

        $template = $this->templateId ? PrintTemplate::findOrFail($this->templateId) : new PrintTemplate;
        $template->fill([
            'name' => $this->form['name'], 'doc_type' => $this->form['doc_type'],
            'invoice_type_id' => $this->form['doc_type'] === 'invoice' && $this->form['invoice_type_id'] !== '' ? (int) $this->form['invoice_type_id'] : null,
            'width_mm' => (float) $this->form['width_mm'], 'height_mm' => (float) $this->form['height_mm'],
            'is_active' => (bool) $this->form['is_active'], 'elements' => $elements,
        ])->save();
        // تصميم واحد فعّال لكل نوع مستند ولكل تصميم فواتير
        if ($template->is_active) {
            PrintTemplate::where('id', '!=', $template->id)->where('doc_type', $template->doc_type)
                ->where(fn ($q) => $template->invoice_type_id ? $q->where('invoice_type_id', $template->invoice_type_id) : $q->whereNull('invoice_type_id'))
                ->get()->each(fn ($t) => $t->update(['is_active' => false]));
        }
        $this->templateId = $template->id;
        $this->elements = $elements;
        $this->message = 'تم حفظ التصميم'.($template->is_active ? ' وهو الفعّال عند الطباعة.' : '.');
    }

    public function deleteTemplate(): void
    {
        if ($this->templateId) {
            PrintTemplate::findOrFail($this->templateId)->delete();
            $this->newTemplate($this->form['doc_type']);
            $this->message = 'تم حذف التصميم.';
        }
    }

    public function render()
    {
        $docType = $this->form['doc_type'] ?? 'invoice';

        return view('livewire.settings.print-designer', [
            'templates' => PrintTemplate::orderBy('doc_type')->orderBy('name')->get(['id', 'name', 'doc_type', 'is_active']),
            'fields' => TemplateFields::FIELDS[$docType],
            'samples' => TemplateFields::samples($docType),
            'columns' => TemplateFields::COLUMNS,
            'kinds' => TemplateFields::KINDS,
            'designs' => InvoiceType::orderBy('menu_order')->pluck('name', 'id'),
        ]);
    }
}
