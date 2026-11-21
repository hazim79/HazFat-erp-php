# الدفعة الرابعة — أدوات التثبيت والصيانة

| الملف | المحتوى |
|---|---|
| Program.ini | `ServerName=CENTER-PC` ، `ProgramPath=D:\AccXp` ، `BackPath=D:\AccXp\Back`: إعداد اتصال العميل بالخادم ومسار النسخ |
| RestoreDb.exe | Delphi، ينفّذ خطوة التثبيت الأخيرة: يسترجع `AccCompany` (إن لم تكن موجودة) و`TreeData` و`WorkingCtrl` من ملفات .bak. الأسماء المنطقية `AccXp_dat/AccXp_log` ⇒ **AccXp.mdf هي ملف قاعدة TreeData (القالب المرجعي)** |
| Rebuild.exe | Delphi، "تحديث وصيانة قاعدة البيانات": ترقية بنية قواعد الشركات القديمة لتطابق TreeData (Alter Table Add/Drop Column، إعادة إنشاء الإجراءات من syscomments، نقل الباركود من MatCard.Barcode/Barcode2 إلى جدول Barcode، حذف التكرار، نسخ تصاميم الطباعة الافتراضية)، إنشاء شركة جديدة بـ `Restore Database NewDBase` + `sp_RenameDb`، صيانة الفواتير وإعادة بناء الأرصدة، تسجيل خروج جميع المستخدمين |
| SecurityModChange.exe | VB6 صغير: تبديل وضع مصادقة SQL Server (SQL only / SQL+Windows) وتغيير كلمة مرور مستخدم |
| saxzip.ocx | Sax Zip ActiveX 1.0 (2001): ضغط النسخ الاحتياطية بصيغة ZIP |

## ما أضافته الدفعة للصورة العامة
- **3 قواعد ثابتة**: AccCompany (سجل الشركات والمستخدمين والقاموس)، TreeData (القالب والمرجع للترقيات)، WorkingCtrl (الدوام) + قاعدة لكل شركة/سنة `RefNNYYYY`.
- **إنشاء شركة جديدة** = استرجاع نسخة من القالب باسم جديد. **الترقية** = مقارنة البنية مع TreeData وإضافة الناقص.
- الترتيب (Collation) المعتمد `Arabic_CI_AS`.
