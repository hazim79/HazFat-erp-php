<?php

/*
 * المصطلحات الافتراضية لحقول البطاقات. يغيّرها المستخدم من "تصميم مصطلحات البرنامج"
 * (تُحفظ التسمية الجديدة في label_overrides بالمفتاح نفسه، مثل account.name).
 */
return [
    'account' => [
        '_title' => 'فتح وتعديل بطاقة حساب',
        'id' => 'رقم الحساب', 'name' => 'اسم الحساب', 'code' => 'الرمز', 'parent_id' => 'الحساب الأصلي',
        'is_group' => 'نوع الحساب', 'final_account' => 'الحساب الختامي', 'security_level' => 'درجة السرية',
        'salesman_account_id' => 'حساب المندوب', 'currency_id' => 'اسم العملة', 'default_price_level' => 'اقتراح الأسعار',
        'special_discount' => 'حسم خاص %', 'credit_limit' => 'الإئتمان المسموح', 'credit_days' => 'مدة الإئتمان',
        'pay_ratio' => 'نسبة الدفع %', 'title' => 'اللقب', 'address' => 'العنوان', 'phone' => 'الهاتف',
        'mobile' => 'الجوال', 'email' => 'البريد الإلكتروني', 'national_id' => 'رقم الهوية', 'tax_number' => 'الرقم الضريبي',
        'commercial_register' => 'رقم السجل', 'area_id' => 'المنطقة', 'street' => 'الشارع', 'route' => 'الخط',
        'cost_center_id' => 'مركز الكلفة', 'linked_store_id' => 'مستودع مرتبط', 'invoice_book_id' => 'دفتر فواتير محدد',
        'expenses_percent' => 'نسبة النفقات %', 'depreciation_rate' => 'نسبة الاهتلاك %',
        'depreciation_account_id' => 'حساب الاهتلاك المجمع', 'depreciation_opening' => 'الاهتلاك المدور',
        'reconcile_balance' => 'رصيد المطابقة', 'reconcile_date' => 'تاريخ المطابقة', 'balance' => 'الرصيد الحالي',
        'notes' => 'ملاحظات',
    ],
    'item' => [
        '_title' => 'فتح وتعديل بطاقة مادة',
        'id' => 'رقم المادة', 'code' => 'رمز المادة', 'name' => 'اسم المادة', 'name_en' => 'الاسم الأجنبي',
        'scientific_name' => 'الاسم العلمي', 'category_id' => 'الصنف', 'item_type_id' => 'نوع المادة',
        'tax_rate' => 'الضريبة المضافة %', 'min_qty' => 'الحد الأدنى', 'max_qty' => 'الحد الأعلى',
        'rounding' => 'تقريب السعر لأقرب', 'regular_price' => 'السعر النظامي', 'inventory_price' => 'سعر الجرد',
        'avg_cost' => 'وسطي الشراء', 'last_cost' => 'آخر شراء', 'max_cost' => 'أعلى شراء',
        'sales_account_id' => 'حساب المبيعات', 'purchase_account_id' => 'حساب المشتريات', 'formula' => 'المعادلة الحسابية',
        'copy_previous_qty' => 'نسخ كمية البند السابق بالفاتورة', 'reconcile_qty' => 'رصيد المطابقة',
        'reconcile_date' => 'تاريخ المطابقة', 'unit_name' => 'اسم الوحدة', 'factor' => 'عامل التحويل',
        'barcode' => 'الباركود', 'bonus_item' => 'المادة الإضافية', 'bonus_min' => 'حد الإضافة',
        'bonus_qty' => 'كمية الإضافة', 'is_active' => 'فعّالة',
    ],
    'category' => ['_title' => 'فتح وتعديل بطاقة صنف رئيسي', 'id' => 'رقم الصنف', 'name' => 'اسم الصنف', 'parent_id' => 'الصنف الأصلي', 'code' => 'الرمز'],
    'item_type' => ['_title' => 'أنواع المواد', 'name' => 'اسم النوع', 'behavior' => 'السلوك'],
    'currency' => [
        '_title' => 'فتح بطاقة عملة', 'id' => 'رقم العملة', 'name' => 'اسم العملة', 'name_plural' => 'الاسم بصيغة الجمع',
        'part_name' => 'اسم جزء العملة', 'part_plural' => 'الأجزاء بصيغة الجمع', 'symbol' => 'رمز العملة',
        'rate' => 'السعر الحالي', 'decimals' => 'عدد الكسور في العرض', 'is_local' => 'العملة المحلية',
    ],
    'store' => ['_title' => 'فتح وتعديل بطاقة مستودع', 'id' => 'رقم المستودع', 'name' => 'اسم المستودع', 'keeper_name' => 'امين المستودع', 'salesman_account_id' => 'حساب المندوب', 'notes' => 'ملاحظات'],
    'cost_center' => ['_title' => 'فتح وتعديل بطاقة مشروع (مركز تكلفة)', 'id' => 'رقم المشروع', 'name' => 'اسم المشروع', 'parent_id' => 'المشروع الأصلي', 'is_group' => 'رئيسي', 'notes' => 'ملاحظات'],
    'area' => ['_title' => 'تعريف المناطق والشوارع', 'id' => 'الرقم', 'name' => 'الاسم', 'parent_id' => 'المنطقة', 'kind' => 'النوع'],
    'similar' => ['_title' => 'فتح وتعديل بطاقة تشابه مواد', 'id' => 'الرقم', 'name' => 'اسم المجموعة', 'notes' => 'ملاحظات', 'items' => 'المواد المتشابهة'],
    'contact' => [
        '_title' => 'ادخال وتعديل معلومات الأرشيف', 'id' => 'الرقم', 'name' => 'الاسم', 'company_manager' => 'مدير الشركة',
        'sales_manager' => 'مدير المبيعات', 'account_id' => 'رقم الحساب', 'item_id' => 'رقم المادة', 'phone1' => 'هاتف 1',
        'phone2' => 'هاتف 2', 'phone3' => 'هاتف 3', 'phone4' => 'هاتف 4', 'po_box' => 'صندوق بريد', 'email' => 'بريد إلكتروني',
        'address' => 'العنوان', 'first_name' => 'الاسم الأول', 'last_name' => 'الكنية', 'father_name' => 'اسم الأب',
        'mother_name' => 'اسم الأم', 'birth' => 'محل وتاريخ الولادة', 'national_id' => 'الرقم الوطني',
        'id_card_no' => 'رقم البطاقة', 'id_issue_date' => 'تاريخ المنح', 'notes' => 'ملاحظات', 'field' => 'المعلومة',
    ],
    'shipment' => [
        '_title' => 'ادخال و تعديل ايصالات الشحن', 'id' => 'رقم الإيصال', 'date' => 'التاريخ', 'invoice_id' => 'رقم الفاتورة',
        'account_id' => 'الحساب', 'sender' => 'المرسل', 'receiver' => 'المستلم', 'receiver_phone' => 'هاتف المستلم',
        'address' => 'العنوان', 'carrier' => 'شركة الشحن', 'tracking_no' => 'رقم التتبع', 'pieces' => 'عدد القطع',
        'weight' => 'الوزن (كغ)', 'cost' => 'أجور الشحن', 'status' => 'الحالة', 'delivered_at' => 'تاريخ التسليم', 'notes' => 'ملاحظات',
    ],
    'recipe' => [
        '_title' => 'ادخال وتعديل نموذج تصنيع', 'id' => 'رقم النموذج', 'name' => 'اسم النموذج', 'account_id' => 'الحساب',
        'cost_center_id' => 'المشروع', 'store_id' => 'المستودع', 'shelf_life_days' => 'مدة الصلاحية (يوم)', 'notes' => 'ملاحظات',
    ],
];
