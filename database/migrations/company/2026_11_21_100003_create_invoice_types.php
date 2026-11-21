<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تصاميم الفواتير (ConfigBill) ودفاتر الفواتير. جداول الفواتير نفسها في المرحلة 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();                  // ConfigBill.Num
            $table->string('name', 100);
            $table->unsignedSmallInteger('menu_order')->default(0);
            $table->string('shortcut', 20)->nullable();
            $table->json('allowed_kinds');                                  // BillKind: أنواع الفواتير المسموحة
            $table->unsignedTinyInteger('default_kind')->default(0);        // BillKindD
            $table->string('start_field', 20)->default('account');          // بداية الفاتورة
            $table->string('tax_mode', 10)->default('none');                // none / item / invoice / both
            $table->json('options')->nullable();                            // BillChoice: خيارات السلوك الـ 31
            $table->json('header_fields')->nullable();                      // BillHed
            $table->json('line_columns')->nullable();                       // BillItems
            $table->json('extra_column_names')->nullable();                 // CollName1..3
            $table->unsignedInteger('default_account_id')->nullable();      // AccNumD
            $table->unsignedInteger('sales_account_id')->nullable();        // SelAcc
            $table->unsignedInteger('sales_return_account_id')->nullable(); // ReSelAcc
            $table->unsignedInteger('purchase_account_id')->nullable();     // BuyAcc
            $table->unsignedInteger('purchase_return_account_id')->nullable(); // ReBuyAcc
            $table->unsignedInteger('sales_discount_account_id')->nullable();  // DiscountAcc1
            $table->unsignedInteger('purchase_discount_account_id')->nullable(); // DiscountAcc2
            $table->unsignedInteger('cash_account_id')->nullable();         // CashAccD
            $table->unsignedInteger('tax_account_id')->nullable();          // TaxAccD
            $table->unsignedSmallInteger('default_store_id')->nullable();   // StoreNumD
            $table->unsignedSmallInteger('default_currency_id')->nullable(); // CurrencyD
            $table->unsignedSmallInteger('default_book_id')->nullable();    // BookD
            $table->unsignedTinyInteger('default_pay_type')->default(0);    // PayKindD: 0 نقدي، 1 آجل
            $table->unsignedTinyInteger('default_price_level')->nullable(); // PricesD
            $table->decimal('default_quantity', 18, 4)->default(1);         // QuantityD
            $table->decimal('min_profit_percent', 8, 4)->default(0);        // LessPrice
            $table->decimal('max_profit_percent', 8, 4)->default(0);        // BegPrice
            $table->decimal('rounding', 18, 4)->default(0);                 // Nearest
            $table->json('devices')->nullable();                            // الميزان، الدرج، شاشة الزبون
            $table->timestamps();
        });

        Schema::create('invoice_books', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 100);
            $table->unsignedSmallInteger('invoice_type_id')->nullable();
            $table->timestamps();
        });

        BakTable::sync('invoice_types');
    }

    public function down(): void
    {
        BakTable::drop('invoice_types');
        Schema::dropIfExists('invoice_books');
        Schema::dropIfExists('invoice_types');
    }
};
