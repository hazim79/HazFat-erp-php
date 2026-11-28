# المرحلة 0 — تصميم قاعدة البيانات (الإصدار الأول للمراجعة)

> المرجع الأساسي: **النظام المرجعي**. كل جدول هنا مقابَل بجدوله في النظام المرجعي (عمود "في النظام المرجعي").
> المحرك: MySQL 8، الترميز `utf8mb4` والترتيب `utf8mb4_unicode_ci`. كل المبالغ والكميات `DECIMAL`.

## 0. القرارات المعتمدة
| القرار | القيمة |
|---|---|
| التشغيل | شبكة محلية: خادم واحد (Laravel + MySQL)، والأجهزة تدخل من المتصفح |
| البلد | **العراق**: العملة الافتراضية دينار عراقي (د.ع، بلا كسور في العرض) + دولار. دليل الحسابات الافتراضي في النظام المرجعي مبني على **النظام المحاسبي الموحد** بمجموعاته الأربع (الموجودات، المطاليب، الاستخدامات، الموارد)، وهي نفس مجموعات النظام العراقي، فنعتمده كما هو. الضريبة اختيارية بنسب قابلة للتعريف (الافتراضي 0)، ولا فوترة إلكترونية إلزامية |
| قواعد البيانات | **قاعدة لكل شركة ولكل سنة مالية** كما في النظام المرجعي + قاعدة مركزية |
| رقم الحساب | يدوي شجري كما في النظام المرجعي |
| أنواع المواد | أنواع أساسية + أنواع يضيفها المستخدم |
| الكسور في العرض | الدينار بلا كسور، والدولار بكسرين (قابل للتعديل لكل عملة) |
| الضريبة | يختار المستخدم مكانها: على المادة، أو على الفاتورة، أو الاثنين |
| الرصيد الافتتاحي | قيد "أرصدة بداية" |
| التدقيق | جدول `_bak` مستقل لكل جدول، كما في النظام المرجعي |
| الأولوية | حسب ترتيب المراحل في الخطة |

## 1. القاعدة المركزية `HazFatErp_main` (تقابل AccCompany)
| الجدول | الحقول الأساسية | في النظام المرجعي |
|---|---|---|
| `companies` | id, name, created_at, notes | Company (الاسم) |
| `company_years` | id, company_id, fiscal_year, start_date, end_date, db_name, is_active, is_closed, external_backup_path | Company (السنة، DataName، Active) |
| `users` | id, name, username, password_hash, is_system_admin, language, is_active | Management (العام) |
| `company_user` | company_id, user_id | — |
| `dictionary` | id, key, text_ar, text_en | Dictionary |
| `label_overrides` | id, key, custom_ar, custom_en | LabelName |
| `workstations` | id, computer_name, last_user_id, last_seen_at, pos_terminal_id | users |

**قاعدة لكل شركة ولكل سنة مالية** كما في النظام المرجعي (`Ref062026`)، باسم `HazFatErp_{رقم الشركة بخانتين}_{السنة}`، مثل `HazFatErp_06_2026`.
- **إنشاء شركة**: تُنشأ قاعدة سنتها الأولى من **القالب** `HazFatErp_template` (يقابل TreeData)، وفيه دليل الحسابات الافتراضي والإعدادات.
- **السنة الجديدة**: تُنشأ بـ "تدوير الميزانية" (المرحلة 8)، أي نسخ البنية والبطاقات والإعدادات من قاعدة السنة السابقة وتوليد أرصدة أول المدة، وتبقى قاعدة السنة السابقة كما هي للرجوع إليها.
- **عند الدخول**: يختار المستخدم الشركة ثم السنة.
- **السنوات السابقة**: تُفتح للعرض أو للتعديل حسب الصلاحية. التقارير داخل السنة الواحدة كما في النظام المرجعي، مع إمكانية اختيار قاعدة سنة أخرى في بعض التقارير وأداة "نقل الحركة".

## 2. قاعدة الشركة — الإعدادات والصلاحيات
| الجدول | الحقول الأساسية | في النظام المرجعي |
|---|---|---|
| `settings` | key, value (JSON): أسماء الأسعار الخمسة، أسماء التصنيفات الأربعة، الترويسات والخطوط، الحسابات الافتراضية (الصندوق، المواد، الأموال)، الفترة المحاسبية، التاريخ الهجري، أزرار سطح المكتب، بطاقات الدفع | Configure |
| `user_settings` | user_id, default_store_id, default_cash_account_id, default_cost_center_id, default_book_id, default_price_level, security_level, period_from, period_to, restrict_to_period | Management |
| `permissions` | id, key, group, name_ar (~100 صلاحية: لكل شاشة إدخال وتقرير + إضافة/تعديل/حذف/طباعة) | أعمدة Management |
| `user_permissions` | user_id, permission_id | Management |
| `{الجدول}_bak` | جدول مستقل لكل جدول (انظر القسم 2.1) | جداول `xxxBak` |

### 2.1 جداول التدقيق `_bak` (كما في النظام المرجعي)
لكل جدول بيانات أو حركات جدولٌ مقابل بنفس الاسم مع `_bak`، مثل `accounts_bak` و`items_bak` و`invoices_bak` و`invoice_lines_bak` و`journals_bak` و`journal_lines_bak`.
- **الأعمدة**: كل أعمدة الجدول الأصلي + أربعة أعمدة تقابل أعمدة النظام المرجعي:

| العمود | الوصف | في النظام المرجعي |
|---|---|---|
| bak_date | وقت التعديل أو الحذف | UpdateDate |
| bak_user_id | المستخدم المنفّذ | UpdateUser |
| bak_kind | 1 تعديل، 2 حذف | UpdateKind |
| bak_version | رقم النسخة للسجل نفسه | UpdateCount |

- **التعبئة**: قبل كل تعديل أو حذف تُنسخ القيمة القديمة إلى جدول `_bak`، داخل المعاملة نفسها.
- **الاستخدام**: تقارير "القيود المحذوفة أو المعدلة" و"الفواتير المحذوفة والمعدلة"، وعرض تاريخ أي سجل.
- **بنيتها تتبع الجدول الأصلي آلياً**: أي حقل يُضاف للأصل يُضاف لنسخته `_bak`، كما يفعل Rebuild.exe في النظام المرجعي.

## 3. البطاقات
### دليل الحسابات `accounts` (يقابل CUSTOMER)
| الحقل | الوصف | في النظام المرجعي |
|---|---|---|
| id | رقم الحساب (نفس منطق الترقيم: 1، 16، 161، 1611) | Num |
| parent_id | الحساب الأصلي | Owner |
| tree_code | ترميز الشجرة للترتيب | TreeNum |
| is_group | رئيسي/فرعي | Kind |
| final_account | الحساب الختامي: 0 تشغيل/إنتاج، 1 متاجرة، 2 أرباح وخسائر، 3 ميزانية، 4 مجموعة رئيسية (مستنتج من القالب) | OwnerM |
| name, code, address, phone, national_id, notes | | Name, Code, Address, Phone, IdNum, Remark |
| currency_id | عملة الحساب | Currency |
| security_level | درجة السرية | Security |
| default_price_level | السعر المقترح للبيع لهذا الحساب | BillPrice |
| special_discount | حسم خاص % | CustDisc |
| credit_limit, credit_days | سقف الائتمان ومدته | BigRas, BigRasAge |
| tag1..tag4 | الشروحات الأربعة | DName1..4 |
| area_id, street, route | التوزيع | Area, Street, Path |
| salesman_group_id | المندوب/المجموعة | Group |
| depreciation_rate, depreciation_account_id, depreciation_opening | الاهتلاك للأصول | DoomRate, DoomAcc, DoomBegin |
| reconcile_balance, reconcile_date | رصيد المطابقة وتاريخه | RasOk, DateOk |
| balance (مخزّن ويُحدَّث آنياً) | الرصيد الحالي | Ras |
| tax_number, mobile, email, commercial_register, cost_center_id, branch_id, linked_store_id, invoice_book_id, expenses_percent | حقول جديدة في بطاقة الحساب في النظام المرجعي 2026 | — |

> الرصيد الافتتاحي **لا** يُخزَّن في البطاقة؛ يُدخل كقيد "أرصدة بداية" (أنظف من RasBegin، والنتيجة نفسها).

**رقم الحساب يدوي شجري كما في النظام المرجعي:**
- يكتب المستخدم رقم الحساب. يقترح النظام الرقم التالي تحت الحساب الأصلي (تحت 161 يقترح 1611 ثم 1612)، ويمكن تغييره.
- الرقم فريد. وإن لم يبدأ رقم الحساب الفرعي برقم أصله ظهر تنبيه لا يمنع الحفظ (القالب يلتزم بالبادئة دائماً).
- لا يُغيَّر رقم حساب عليه حركات إلا بأداة "نقل حركة حساب إلى حساب آخر" (المرحلة 8).
- `tree_code` يولّده النظام للترتيب، ولا يكتبه المستخدم.

### العملات ومراكز الكلفة والمناطق والمستودعات
| الجدول | الحقول | في النظام المرجعي |
|---|---|---|
| `currencies` | id, name, name_plural, part_name, part_plural, symbol, rate, decimals, is_local | CURRENCY |

> القالب: 1 دينار عراقي (د.ع، عملة محلية، `decimals = 0`، الجزء فلس)، 2 دولار ($، `decimals = 2`، الجزء سنت). الحساب يتم دائماً بدقة 4 خانات، و`decimals` للعرض والتقريب في الطباعة فقط.
| `currency_rates` | currency_id, date, rate (سجل الأسعار) | LastPrice/PriceDate |
| `cost_centers` | id, parent_id, is_group, name, notes | PROJECT |
| `areas` | id, parent_id, kind (منطقة/شارع)، name | Area |
| `stores` | id, name, keeper_name, salesman_account_id, notes | StoreCard |

### المواد
| الجدول | الحقول الأساسية | في النظام المرجعي |
|---|---|---|
| `item_categories` | id, parent_id, name, code, level | MATCARD (Kind=1) + Tree1..7 |
| `item_types` | id, name, name_en, behavior, is_system | MATCARD.Kind |
| `items` | id, code, name, name_en, scientific_name, category_id, item_type_id, tax_rate, min_qty, max_qty, rounding, sales_account_id, purchase_account_id, picture, tag1..tag4, is_active | MATCARD |
| (حقول الكلفة في `items`) | avg_cost, last_cost, last_cost_date, max_cost, regular_price, inventory_price | MPrice, LastPrice, MaxPrice, RegularPrice, JardPrice |
| `item_units` | item_id, unit_no (1 أساسية، 2 ثانية...)، name, factor | Coin, Coin2, Coin2Conv |
| `item_prices` | item_id, unit_no, level (1..5)، price | Price1..5, Price21..25 |
| `item_pricing_rules` | item_id, level, base (ثابت/وسطي الكلفة/آخر كلفة/أعلى كلفة/النظامي/الجرد)، percent | SelPrice + CalcPrice |
| `item_barcodes` | barcode (فريد)، item_id, unit_no | Barcode |
| `item_bonuses` | item_id, bonus_item_id, min_qty, bonus_qty, is_free | BonusMat/Min/Quant 1..3 |
| `item_stock` | item_id, store_id, qty | MatSto |
| `similar_groups` + `similar_group_items` | المواد المشابهة | SimilarH, Similar |

**أنواع المواد `item_types`:**
- لكل نوع **سلوك** (`behavior`) يحدد تعامل المحركات معه. الأنواع الأساسية لا تُحذف (`is_system`):

| السلوك | المعنى |
|---|---|
| stock | مخزني: له رصيد وكلفة |
| service | خدمي: يُباع ولا رصيد له |
| kit | مجمّع: بيعه يُخرج مكوناته |
| meal | وجبة: بيعه يُخرج مكونات وصفته (المطاعم) |
| raw | مادة أولية: تدخل في التصنيع والوصفات |

- يضيف المستخدم أنواعاً بأسماء جديدة (مثل "مواد تغليف"، "قطع غيار"، "مستهلكات") ويختار لكل منها أحد هذه السلوكيات. تظهر الأنواع في البحث والتقارير والتصفية.

## 4. الحركات
### أنواع المستندات (تقابل BillH.Kind)
| الرمز | النوع | في النظام المرجعي |
|---|---|---|
| 0 | فاتورة بيع | 0 |
| 1 | فاتورة شراء | 1 |
| 2 | مردود بيع | 2 |
| 3 | مردود شراء | 3 |
| 4 | أرصدة أول المدة (مواد) | 4 |
| 5 / 6 | عرض سعر بيع / شراء | 5 / 6 (مؤكد من قائمة أنواع الفواتير في النظام المرجعي 2026) |
| 7 | مناقلة بين المستودعات | 7 |
| 8 | عملية تصنيع | 8 |
| 9 / 10 | طلبية بيع / شراء | 9 / 10 (مؤكد من القالب ومن النظام المرجعي 2026) |
| 11 | مذكرة إدخال (استلام مخزني) | جديد في النظام المرجعي 2026 |
| 12 | مذكرة إخراج (صرف مخزني) | جديد في النظام المرجعي 2026 |
| 13 | طلبية تصنيع | جديد في النظام المرجعي 2026 |

### `invoice_types` (تقابل ConfigBill) — "تصاميم الفواتير"
كل تصميم شاشة فواتير مستقلة لها بند في القائمة واختصار، كما في النظام المرجعي (حتى 36 تصميماً).

id, name, menu_order, shortcut, allowed_kinds (JSON، يقابل BillKind)، default_kind, start_field (يقابل "بداية الفاتورة")، options (JSON: خيارات السلوك الـ 31، يقابل BillChoice)، header_fields و line_columns (JSON: يقابل BillHed وBillItems)، max_profit_percent, rounding, tax_mode (none / item / invoice / both), default_account_id, sales_account_id, sales_return_account_id, purchase_account_id, purchase_return_account_id, sales_discount_account_id, purchase_discount_account_id, cash_account_id, tax_account_id, default_store_id, default_currency_id, default_pay_type, default_price_level, min_profit_percent, visible_columns (JSON)، extra_column_names (3)، scale_settings (JSON)، devices (JSON: الدرج، شاشة الزبون).

**مكان الضريبة (`tax_mode`)** يختاره المستخدم لكل نوع فاتورة، والقيمة الافتراضية من الإعدادات العامة:
- `none`: بلا ضريبة.
- `item`: نسبة المادة (`items.tax_rate`) تُحسب في كل سطر (`invoice_lines.tax`)، كما في النظام المرجعي (TaxI).
- `invoice`: نسبة واحدة على صافي الفاتورة (`invoices.tax_rate`).
- `both`: ضريبة الأسطر + ضريبة إضافية على الفاتورة.

في كل الحالات تُرحَّل الضريبة في سطر مستقل على حساب الضريبة.

### `invoice_books` (دفاتر الفواتير)
id, name, invoice_type_id, next_serial.

### `invoices` (تقابل BILLH)
| الحقل | في النظام المرجعي |
|---|---|
| id | Num |
| kind, invoice_type_id, book_id | Kind, Book |
| serial_no (المسلسل ضمن النوع والدفتر) | BNum |
| doc_no (رقم الوثيقة اليدوي) | DNum |
| date, time | Date, Time |
| account_id | AccNum |
| store_id, to_store_id (للمناقلة) | StoreAcc / InStoreNum |
| cash_account_id, pay_type (نقدي/آجل) | CashAcc, PayKind |
| price_level | PriceKind |
| discount_type (0 حسم قيمة، 1 إضافة قيمة، 2 حسم %، 3 إضافة %)، discount_value, discount_account_id | DiscountK, Discount, DiscountAcc |
| paid_amount | Payment |
| currency_id, rate | Currency, CurrencyP |
| tax_account_id, tax_currency_id, tax_rate | TaxAcc, TaxC, TaxCP |
| cost_center_id | ProNum |
| salesman_id | GroupNum |
| order_id, quote_id | OrderNum, OfferNum |
| due_date | DeserveDate |
| journal_id (القيد المولّد) | DayNum |
| notes | Remark |
| pos_shift_id, restaurant_order_id (للمرحلتين 6 و7) | — |
| created_by, updated_by, created_at, updated_at | UserNo, UDate |

### `invoice_lines` (تقابل Bill)
id, invoice_id, line_no, item_id, unit_no, qty, qty2, price, line_discount, value, tax, store_id, expiry_date, serial_no, notes, col1, col2, col3, is_bonus,
**cost_price** (كلفة الوحدة وقت الحركة) و**stock_after** (رصيد المادة بعد الحركة)، ويحسبهما محرك الكلفة. تقابل MatPrice وMatQuantity.
إضافات التنفيذ: factor و qty_base (الكمية بالوحدة الأساسية)، net_value_local (قيمة البند بعد حصته من حسم الفاتورة ونفقاتها بالعملة المحلية، وهي أساس كلفة الإدخال)، avg_after (الوسطي بعد الحركة)، direction (للتصنيع: 0 مادة داخلة، 1 ناتجة).
وفي `invoices`: total, discount_amount, tax_amount, net، والنفقات (expense_amount وحساباها المدين والدائن)، و recipe_id/recipe_multiplier لعملية التصنيع.

### القيود
| الجدول | الحقول | في النظام المرجعي |
|---|---|---|
| `journals` | id, kind (1 قيد بسيط، 2 سند قيد مركب، 3 يومية صندوق، 4 يومية مركبة، 5 إيصال قبض، 6 إيصال دفع، 7 أمر قبض، 8 أمر دفع، 9 أمر صرف، 10 أرصدة بداية المدة، 11 قيد سندات ديون، 12 تسديد سند دين، 15 حسم، 20+نوع الفاتورة للقيد الآلي)، serial_no (مسلسل لكل نوع)، date, doc_no, account_id و cash_account_id (للإيصالات والأوامر)، amount, person_name (الدافع/المستلم)، cheque_no, source_type, source_id, cost_center_id, currency_id, rate, created_by... | DAYH |
| `journal_lines` | id, journal_id, line_no, account_id, contra_account_id, **amount** (موجب مدين / سالب دائن، بعملة السطر)، amount_local, currency_id, rate, notes, cost_center_id, is_reconciled | Day |

> قاعدة النظام المرجعي: مبلغ واحد بإشارة (+ مدين / − دائن)، والحساب المقابل في السطر نفسه. نحافظ عليها لأن كل تقارير النظام المرجعي مبنية عليها.

### الأوراق التجارية والشيكات (تقابل DeptH/Dept)
- `papers`: id, kind (0 أوراق قبض، 1 أوراق دفع، 2 شيكات قبض، 3 شيكات دفع)، date, account_id, papers_account_id, cost_center_id, currency_id, rate, total, guarantor, journal_id.
- `paper_lines`: id, paper_id, line_no, number, amount, due_date, notes, status (قائم/مسدد/مرتجع)، settled_at, settle_cash_account_id, commission, commission_account_id, settle_journal_id.

### التصنيع (يقابل FactH/Fact)
- `recipes`: id, name, account_id, cost_center_id, currency_id, rate, shelf_life_days, notes.
- `recipe_lines`: recipe_id, line_no, item_id, unit_no, direction (داخل/ناتج)، qty, store_id.
- `recipe_costs`: recipe_id, line_no, account_id, amount, notes (حتى 8 مصاريف في النظام المرجعي، وهنا بلا حد).
- عملية التصنيع = مستند من نوع 8: مكونات تخرج وناتج يدخل، مع توزيع الكلفة والمصاريف.

### وحدات أخرى
| الجدول | في النظام المرجعي |
|---|---|
| `shipments` (إيصالات الشحن) | DHL |
| `salesman_visits` | Visits |
| `profit_distributions` + `profit_distribution_lines` | AllotmentH/B |
| `contacts` (الأرشيف ودفتر الهاتف، مع حقول مخصصة JSON) | PhonBook, PhonName |
| `print_templates` (تصميم الفواتير والإيصالات والسندات، JSON بالمليمتر) | CShowBill, CReceipt(H), CShowDept(H) |
| `label_templates` (لصاقات الباركود) | BarCard |
| `report_presets` (خيارات التقارير المحفوظة) | ShowChoice |

## 5. المحركات (منطق النظام المرجعي)
1. **الترحيل الآلي** عند حفظ أي فاتورة من الأنواع 0–3 (يحاكي PutDay):
   - الصافي = المجموع − الحسم (أو + الإضافة) + الضريبة.
   - سطر الحساب (زبون/مورد، أو الصندوق إن كانت نقدية) بالصافي، مقابل حساب المبيعات/المشتريات/المردود. وإن عُرِّف حساب مبيعات/مشتريات لكل مادة، يُجمَّع حسب الحساب.
   - سطر الحسم على حساب الحسم، وسطر الضريبة على حساب الضريبة، وسطر الدفعة النقدية (الحساب ← الصندوق).
   - إشارات: البيع والمردود حسب نوعه، والمبالغ × سعر العملة.
   - عند التعديل يُعاد بناء القيد نفسه (رقمه ثابت)، وعند الحذف يُحذف.
2. **محرك الكلفة** (يحاكي UpdateBill/RebBill): متوسط مرجّح متحرك لكل مادة، بترتيب (التاريخ، النوع، الرقم). أي تعديل على حركة قديمة يعيد احتساب `cost_price` و`stock_after` لكل الحركات اللاحقة لتلك المادة، ثم يحدّث `items.avg_cost` و`item_stock`.
3. **التسعير** (يحاكي CalcPrice): السعر = قاعدة (وسطي، آخر، أعلى، نظامي، جرد) × (1 + النسبة)، ثم التقريب لأقرب قيمة.
4. **الأرصدة**: `accounts.balance` يُحدَّث داخل المعاملة نفسها (UpdateCust)، مع أمر "إعادة بناء الأرصدة" (RebCust).
5. **الترقيم**: تلقائي لكل نوع ودفتر (AutoNum/AutoBNum/AutoDNum)، بقفل ضد التكرار بين الأجهزة.
6. **التدقيق**: كل تعديل أو حذف يحفظ النسخة السابقة في جدول `_bak` المقابل.
7. **تدوير السنة** (المرحلة 8، يحاكي Rotate/RotateMat): إنشاء قاعدة السنة الجديدة `HazFatErp_{NN}_{YYYY+1}`، ونقل البطاقات والإعدادات، وترحيل الربح إلى الأرباح المدورة، وتوليد قيد أرصدة بداية للحسابات ومستند أول المدة (نوع 4) للمواد بالأسعار المختارة، مع خيار استبعاد الحسابات والمواد ذات الرصيد الفارغ.

## 6. الجداول المؤجلة (تُفصَّل في مراحلها)
- **المرحلة 6 (الكاشير)**: `pos_terminals`, `pos_shifts` (فتح/إغلاق، النقد الافتتاحي، المطابقة)، `payment_methods`, `invoice_payments` (دفع متعدد)، `held_invoices`, `loyalty_cards`, `loyalty_transactions`.
- **المرحلة 7 (المطاعم)**: `halls`, `dining_tables`, `menu_categories`, `modifiers` + `item_modifiers`, `kitchen_stations` (طابعة أو شاشة لكل قسم)، `restaurant_orders` + `restaurant_order_lines` (صالة/سفري/توصيل، الحالة)، `drivers`, `deliveries`. الوجبة = مادة من نوع "وجبة" لها وصفة في `recipes`، وبيعها ينقص مكوناتها.

## 7. ما سيُستورد من النظام المرجعي (المرحلة 8)
CUSTOMER → accounts، MATCARD → items/units/prices/categories، Barcode → item_barcodes، StoreCard → stores، CURRENCY → currencies، PROJECT → cost_centers، وأرصدة آخر المدة → قيود ومستندات أول المدة.
