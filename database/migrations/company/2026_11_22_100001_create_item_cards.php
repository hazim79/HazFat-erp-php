<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * المرحلة 2: بطاقات المواد والأصناف والمناطق والأرشيف.
 * (تقابل MATCARD و Barcode و MatSto و Similar(H) و Area و PhonBook في النظام المرجعي.)
 */
return new class extends Migration
{
    private const AUDITED = [
        'item_categories', 'item_types', 'items', 'item_units', 'item_prices', 'item_pricing_rules',
        'item_barcodes', 'item_bonuses', 'similar_groups', 'areas', 'contacts',
    ];

    public function up(): void
    {
        // شجرة الأصناف (الصنف الرئيسي) بلا حد للمستويات
        Schema::create('item_categories', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('parent_id')->nullable()->index();
            $table->string('tree_code', 255)->index();
            $table->string('name', 100);
            $table->string('code', 30)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        // أنواع المواد: أساسية + يضيفها المستخدم، ولكل نوع سلوك
        Schema::create('item_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 60);
            $table->string('name_en', 60)->nullable();
            $table->string('behavior', 10);            // stock / service / kit / meal / raw
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();               // رقم المادة
            $table->string('code', 30)->nullable()->index();        // رمز المادة
            $table->string('name', 150)->index();
            $table->string('name_en', 150)->nullable();             // الاسم الأجنبي
            $table->string('scientific_name', 150)->nullable();     // الاسم العلمي
            $table->unsignedInteger('category_id')->nullable()->index();
            $table->unsignedSmallInteger('item_type_id')->default(1);
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->decimal('min_qty', 18, 4)->default(0);          // الحد الأدنى
            $table->decimal('max_qty', 18, 4)->default(0);          // الحد الأعلى
            $table->decimal('rounding', 18, 4)->default(0);         // تقريب السعر لأقرب
            $table->decimal('regular_price', 18, 4)->default(0);    // السعر النظامي
            $table->decimal('inventory_price', 18, 4)->default(0);  // سعر الجرد
            $table->decimal('avg_cost', 18, 4)->default(0);         // وسطي الشراء (يحسبه محرك الكلفة)
            $table->decimal('last_cost', 18, 4)->default(0);        // آخر شراء
            $table->date('last_cost_date')->nullable();
            $table->decimal('max_cost', 18, 4)->default(0);         // أعلى شراء
            $table->unsignedInteger('sales_account_id')->nullable();
            $table->unsignedInteger('purchase_account_id')->nullable();
            $table->string('formula', 100)->nullable();             // المعادلة الحسابية
            $table->boolean('copy_previous_qty')->default(false);   // نسخ كمية البند السابق
            $table->string('picture', 255)->nullable();
            $table->string('tag1', 60)->nullable();
            $table->string('tag2', 60)->nullable();
            $table->string('tag3', 60)->nullable();
            $table->string('tag4', 60)->nullable();
            $table->decimal('reconcile_qty', 18, 4)->nullable();    // رصيد المطابقة
            $table->date('reconcile_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        // الوحدات: 1 الأساسية، 2 الثانية، ... وعامل التحويل إلى الأساسية
        Schema::create('item_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('item_id');
            $table->unsignedTinyInteger('unit_no');
            $table->string('name', 30);
            $table->decimal('factor', 18, 6)->default(1);
            $table->timestamps();
            $table->unique(['item_id', 'unit_no']);
        });

        // الأسعار الخمسة لكل وحدة
        Schema::create('item_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('item_id');
            $table->unsignedTinyInteger('unit_no');
            $table->unsignedTinyInteger('level');                  // 1..5
            $table->decimal('price', 18, 4)->default(0);
            $table->timestamps();
            $table->unique(['item_id', 'unit_no', 'level']);
        });

        // طريقة حساب كل سعر: ثابت، أو نسبة من أساس
        Schema::create('item_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('item_id');
            $table->unsignedTinyInteger('level');                  // 1..5
            $table->string('base', 12)->default('fixed');          // fixed/avg_cost/last_cost/max_cost/regular/inventory/discount
            $table->decimal('percent', 8, 4)->default(0);
            $table->timestamps();
            $table->unique(['item_id', 'level']);
        });

        Schema::create('item_barcodes', function (Blueprint $table) {
            $table->id();
            $table->string('barcode', 40)->unique();
            $table->unsignedInteger('item_id')->index();
            $table->unsignedTinyInteger('unit_no')->default(1);
            $table->timestamps();
        });

        // المواد الإضافية (الهدايا) حتى 3 لكل مادة في المرجع، وهنا بلا حد
        Schema::create('item_bonuses', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('item_id')->index();
            $table->unsignedInteger('bonus_item_id');
            $table->decimal('min_qty', 18, 4);                    // حد الإضافة
            $table->decimal('bonus_qty', 18, 4);                  // كمية الإضافة
            $table->boolean('is_free')->default(true);
            $table->timestamps();
        });

        // رصيد المادة في كل مستودع (يحدّثه محرك الكلفة في المرحلة 4)
        Schema::create('item_stock', function (Blueprint $table) {
            $table->unsignedInteger('item_id');
            $table->unsignedSmallInteger('store_id');
            $table->decimal('qty', 18, 4)->default(0);
            $table->primary(['item_id', 'store_id']);
        });

        Schema::create('similar_groups', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->string('name', 100);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('similar_group_items', function (Blueprint $table) {
            $table->unsignedInteger('similar_group_id');
            $table->unsignedInteger('item_id');
            $table->primary(['similar_group_id', 'item_id']);
        });

        // المناطق والشوارع (شجرة)
        Schema::create('areas', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->unsignedInteger('parent_id')->nullable()->index();
            $table->unsignedTinyInteger('kind')->default(1);       // 1 منطقة، 2 شارع/خط
            $table->string('name', 100);
            $table->timestamps();
        });

        // الأرشيف ودفتر الهاتف
        Schema::create('contacts', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->string('name', 150)->index();
            $table->string('company_manager', 100)->nullable();
            $table->string('sales_manager', 100)->nullable();
            $table->unsignedInteger('account_id')->nullable();
            $table->unsignedInteger('item_id')->nullable();
            $table->string('phone1', 30)->nullable();
            $table->string('phone2', 30)->nullable();
            $table->string('phone3', 30)->nullable();
            $table->string('phone4', 30)->nullable();
            $table->string('po_box', 30)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('first_name', 60)->nullable();
            $table->string('last_name', 60)->nullable();
            $table->string('father_name', 60)->nullable();
            $table->string('mother_name', 60)->nullable();
            $table->string('birth', 100)->nullable();            // محل وتاريخ الولادة
            $table->string('national_id', 30)->nullable();
            $table->string('id_card_no', 30)->nullable();
            $table->string('id_issue_date', 30)->nullable();
            $table->json('fields')->nullable();                  // المعلومة 1..24
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        // الأنواع الأساسية (لا تُحذف)
        $now = now();
        DB::table('item_types')->insert([
            ['id' => 1, 'name' => 'مخزني', 'name_en' => 'Stock', 'behavior' => 'stock', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'خدمي', 'name_en' => 'Service', 'behavior' => 'service', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'name' => 'مجمّع', 'name_en' => 'Kit', 'behavior' => 'kit', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 4, 'name' => 'وجبة', 'name_en' => 'Meal', 'behavior' => 'meal', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 5, 'name' => 'مادة أولية', 'name_en' => 'Raw material', 'behavior' => 'raw', 'is_system' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        foreach (self::AUDITED as $table) {
            BakTable::sync($table);
        }
    }

    public function down(): void
    {
        foreach (self::AUDITED as $table) {
            BakTable::drop($table);
        }
        foreach (['contacts', 'areas', 'similar_group_items', 'similar_groups', 'item_stock', 'item_bonuses',
            'item_barcodes', 'item_pricing_rules', 'item_prices', 'item_units', 'items', 'item_types', 'item_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
