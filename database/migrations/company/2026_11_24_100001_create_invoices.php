<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المرحلة 4: الفواتير (BILLH/Bill) لكل الأنواع، ونماذج التصنيع (FactH/Fact)، وإيصالات الشحن (DHL).
 */
return new class extends Migration
{
    private const AUDITED = ['invoices', 'invoice_lines', 'recipes', 'recipe_lines', 'recipe_costs', 'shipments'];

    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->increments('id');                                        // BillH.Num
            $table->unsignedTinyInteger('kind')->index();                    // InvoiceType::KINDS
            $table->unsignedSmallInteger('invoice_type_id');                 // التصميم
            $table->unsignedSmallInteger('book_id')->default(1);             // Book
            $table->unsignedInteger('serial_no');                            // BNum
            $table->string('doc_no', 30)->nullable();                        // DNum
            $table->date('date')->index();
            $table->time('time')->nullable();
            $table->unsignedInteger('account_id')->nullable();               // AccNum
            $table->unsignedSmallInteger('store_id')->default(1);            // StoreAcc
            $table->unsignedSmallInteger('to_store_id')->nullable();         // InStoreNum (المناقلة)
            $table->unsignedInteger('cash_account_id')->nullable();          // CashAcc
            $table->unsignedTinyInteger('pay_type')->default(0);             // PayKind: 0 نقدي، 1 آجل
            $table->unsignedTinyInteger('price_level')->nullable();          // PriceKind
            $table->decimal('total', 18, 4)->default(0);                     // مجموع البنود
            $table->unsignedTinyInteger('discount_type')->default(0);        // 0 حسم قيمة، 1 إضافة قيمة، 2 حسم %، 3 إضافة %
            $table->decimal('discount_value', 18, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);           // الحسم المحسوب (موجب حسم، سالب إضافة)
            $table->unsignedInteger('discount_account_id')->nullable();
            $table->decimal('tax_rate', 8, 4)->default(0);                   // ضريبة الفاتورة
            $table->decimal('tax_amount', 18, 4)->default(0);                // ضريبة الأسطر + الفاتورة
            $table->unsignedInteger('tax_account_id')->nullable();
            $table->decimal('expense_amount', 18, 4)->default(0);            // النفقات (2026)
            $table->unsignedInteger('expense_debit_account_id')->nullable();
            $table->unsignedInteger('expense_credit_account_id')->nullable();
            $table->decimal('net', 18, 4)->default(0);                       // الصافي
            $table->decimal('paid_amount', 18, 4)->default(0);               // Payment
            $table->unsignedSmallInteger('currency_id')->default(1);
            $table->decimal('rate', 18, 6)->default(1);
            $table->unsignedSmallInteger('cost_center_id')->nullable();      // ProNum
            $table->unsignedInteger('salesman_account_id')->nullable();      // GroupNum
            $table->unsignedInteger('recipe_id')->nullable();                // نموذج التصنيع (النوع 8)
            $table->decimal('recipe_multiplier', 18, 4)->nullable();
            $table->date('due_date')->nullable();                            // DeserveDate
            $table->unsignedInteger('journal_id')->nullable();               // DayNum
            $table->string('notes', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['kind', 'book_id', 'serial_no']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('invoice_id')->index();
            $table->unsignedSmallInteger('line_no');
            $table->unsignedInteger('item_id')->index();
            $table->unsignedTinyInteger('unit_no')->default(1);
            $table->decimal('factor', 18, 6)->default(1);                    // عامل الوحدة وقت الحركة
            $table->decimal('qty', 18, 4);
            $table->decimal('qty_base', 18, 4);                              // الكمية بالوحدة الأساسية
            $table->decimal('price', 18, 4)->default(0);
            $table->decimal('line_discount', 18, 4)->default(0);
            $table->decimal('value', 18, 4)->default(0);                     // الكمية × السعر − الحسم
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->decimal('tax', 18, 4)->default(0);
            $table->unsignedSmallInteger('store_id')->nullable();
            $table->unsignedTinyInteger('direction')->nullable();            // التصنيع: 0 داخل (مكوّن)، 1 ناتج
            $table->date('expiry_date')->nullable();
            $table->string('serial_number', 60)->nullable();
            $table->boolean('is_bonus')->default(false);
            $table->string('notes', 255)->nullable();
            $table->string('col1', 60)->nullable();
            $table->string('col2', 60)->nullable();
            $table->string('col3', 60)->nullable();
            $table->decimal('net_value_local', 18, 4)->default(0);           // قيمة البند بعد الحسم والنفقات بالعملة المحلية
            $table->decimal('cost_price', 18, 4)->default(0);                // MatPrice: كلفة الوحدة الأساسية وقت الحركة
            $table->decimal('stock_after', 18, 4)->default(0);               // MatQuantity: رصيد المادة بعد الحركة
            $table->decimal('avg_after', 18, 4)->default(0);                 // الوسطي بعد الحركة
            $table->timestamps();
        });

        Schema::create('recipes', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();                        // FactH.Num
            $table->string('name', 150);
            $table->unsignedInteger('account_id')->nullable();
            $table->unsignedSmallInteger('cost_center_id')->nullable();
            $table->unsignedSmallInteger('store_id')->nullable();
            $table->unsignedInteger('shelf_life_days')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('recipe_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('recipe_id')->index();
            $table->unsignedSmallInteger('line_no');
            $table->unsignedInteger('item_id');
            $table->unsignedTinyInteger('unit_no')->default(1);
            $table->unsignedTinyInteger('direction');                        // 0 داخل (مكوّن)، 1 ناتج
            $table->decimal('qty', 18, 4);
            $table->unsignedSmallInteger('store_id')->nullable();
            $table->timestamps();
        });

        Schema::create('recipe_costs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('recipe_id')->index();
            $table->unsignedSmallInteger('line_no');
            $table->unsignedInteger('account_id')->nullable();
            $table->decimal('amount', 18, 4);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();                        // DHL.Num
            $table->date('date');
            $table->unsignedInteger('invoice_id')->nullable();
            $table->unsignedInteger('account_id')->nullable();
            $table->string('sender', 150)->nullable();
            $table->string('receiver', 150)->nullable();
            $table->string('receiver_phone', 30)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('carrier', 100)->nullable();
            $table->string('tracking_no', 60)->nullable();
            $table->unsignedSmallInteger('pieces')->default(1);
            $table->decimal('weight', 18, 3)->nullable();
            $table->decimal('cost', 18, 4)->default(0);
            $table->unsignedTinyInteger('status')->default(0);               // 0 قيد الشحن، 1 مُسلَّم، 2 مرتجع
            $table->date('delivered_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        foreach (self::AUDITED as $table) {
            BakTable::sync($table);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::AUDITED) as $table) {
            BakTable::drop($table);
            Schema::dropIfExists($table);
        }
    }
};
