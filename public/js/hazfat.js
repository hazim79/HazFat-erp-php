// اختصارات لوحة المفاتيح كما في النظام المرجعي.
// - داخل أي نافذة: الضغط على F5/F3/F8/PgUp/PgDn/Esc ينقر الزر الذي يحمل data-key بنفس الاسم.
// - من أي مكان: Ctrl+حرف يفتح الشاشة المربوطة بالبند الذي يحمل data-shortcut بنفس الاختصار.
(function () {
  const windowKeys = ['F2', 'F3', 'F4', 'F5', 'F6', 'F7', 'F8', 'F9', 'PageUp', 'PageDown', 'Escape'];

  // الحرف العربي على كل مفتاح (لوحة Windows العربية 101)، حتى يعمل Ctrl+ح مهما كانت لغة الكتابة
  const arabicByCode = {
    KeyQ: 'ض', KeyW: 'ص', KeyE: 'ث', KeyR: 'ق', KeyT: 'ف', KeyY: 'غ', KeyU: 'ع', KeyI: 'ه', KeyO: 'خ', KeyP: 'ح',
    BracketLeft: 'ج', BracketRight: 'د', KeyA: 'ش', KeyS: 'س', KeyD: 'ي', KeyF: 'ب', KeyG: 'ل', KeyH: 'ا', KeyJ: 'ت',
    KeyK: 'ن', KeyL: 'م', Semicolon: 'ك', Quote: 'ط', KeyZ: 'ئ', KeyX: 'ء', KeyC: 'ؤ', KeyV: 'ر', KeyN: 'ى',
    KeyM: 'ة', Comma: 'و', Period: 'ز', Slash: 'ظ'
  };

  function shortcutsOf(e) {
    if (!e.ctrlKey || e.altKey) return [];
    const out = [];
    if (arabicByCode[e.code]) out.push('Ctrl+' + arabicByCode[e.code]);
    out.push('Ctrl+' + (e.key.length === 1 ? e.key.toLowerCase() : e.key));
    return out;
  }

  document.addEventListener('keydown', function (e) {
    // F1: دليل المستخدم في نافذة جديدة
    if (e.key === 'F1' && !e.ctrlKey && !e.altKey) {
      const help = document.querySelector('a[data-shortcut="F1"]');
      if (help) {
        e.preventDefault();
        window.open(help.href, 'hazfat-help');
      }
      return;
    }
    if (windowKeys.includes(e.key) && !e.ctrlKey && !e.altKey) {
      // النافذة المنبثقة المفتوحة (مثل نافذة الدفع في الكاشير) لها الأولوية
      const scope = document.querySelector('[aria-modal="true"]') || document;
      const button = scope.querySelector('[data-key="' + e.key + '"]:not([disabled])');
      if (button) {
        e.preventDefault();
        // يُخرج المؤشر من الحقل أولاً: Livewire لا يحدّث الحقل الذي فيه المؤشر،
        // فبدون ذلك يبقى الحقل يعرض قيمة السجل السابق بعد PgUp/PgDn
        if (document.activeElement && document.activeElement.blur && e.key !== 'F4') {
          document.activeElement.dispatchEvent(new Event('change', { bubbles: true }));
          document.activeElement.blur();
        }
        button.click();
      }
      return;
    }

    for (const combo of shortcutsOf(e)) {
      const link = document.querySelector('a[data-shortcut="' + combo + '"]');
      if (link) {
        e.preventDefault();
        link.click();
        return;
      }
    }
  });

  // Enter ينقل للحقل التالي داخل نوافذ الإدخال (كما في النظام المرجعي)، إلا في الأزرار ومناطق النص
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || e.shiftKey) return;
    const el = e.target;
    if (!el.closest || !el.closest('.hz-window-body') || el.tagName === 'TEXTAREA' || el.tagName === 'BUTTON') return;
    const fields = Array.from(el.closest('.hz-window').querySelectorAll('input:not([type=hidden]):not([disabled]), select:not([disabled])'));
    const next = fields[fields.indexOf(el) + 1];
    if (next) {
      e.preventDefault();
      next.focus();
      if (next.select) next.select();
    }
  });
})();
