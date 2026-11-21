<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * البطاقات الأساسية التي يحتاجها القالب: العملات، مراكز الكلفة، المستودعات، دليل الحسابات.
 * (بقية البطاقات — المواد والأصناف والمناطق — في المرحلة 2.)
 */
return new class extends Migration
{
    private const AUDITED = ['currencies', 'cost_centers', 'stores', 'accounts'];

    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();                   // CURRENCY.Num
            $table->string('name', 50);
            $table->string('name_plural', 50)->nullable();
            $table->string('part_name', 50)->nullable();
            $table->string('part_plural', 50)->nullable();
            $table->string('symbol', 10)->nullable();                        // Ramz
            $table->decimal('rate', 18, 6)->default(1);                      // LastPrice
            $table->unsignedTinyInteger('decimals')->default(0);
            $table->boolean('is_local')->default(false);
            $table->timestamps();
        });

        Schema::create('cost_centers', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();                   // PROJECT.Num
            $table->unsignedSmallInteger('parent_id')->nullable();
            $table->boolean('is_group')->default(false);
            $table->string('name', 100);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();                   // StoreCard.Num
            $table->string('name', 100);
            $table->string('keeper_name', 100)->nullable();                  // GuardName
            $table->unsignedInteger('salesman_account_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();                        // رقم الحساب اليدوي الشجري (CUSTOMER.Num)
            $table->unsignedInteger('parent_id')->nullable()->index();       // Owner
            $table->string('tree_code', 255)->index();                       // يولّده النظام للترتيب
            $table->boolean('is_group')->default(false);                     // Kind: رئيسي/فرعي
            $table->unsignedTinyInteger('final_account')->default(3);        // OwnerM: 0 تشغيل، 1 متاجرة، 2 أرباح وخسائر، 3 ميزانية، 4 عام
            $table->string('name', 150);
            $table->string('code', 30)->nullable();
            $table->unsignedSmallInteger('currency_id')->default(1);
            $table->unsignedTinyInteger('security_level')->default(0);
            $table->unsignedTinyInteger('default_price_level')->nullable();  // BillPrice
            $table->decimal('special_discount', 8, 4)->default(0);           // CustDisc
            $table->decimal('credit_limit', 18, 4)->default(0);              // BigRas
            $table->unsignedSmallInteger('credit_days')->default(0);         // BigRasAge
            $table->decimal('pay_ratio', 8, 4)->default(0);                  // PayRatio
            $table->unsignedTinyInteger('title')->default(0);                // Mr: بلا لقب/السيد/السيدة
            $table->string('address', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email', 100)->nullable();
            $table->string('national_id', 30)->nullable();                   // IdNum
            $table->string('tax_number', 30)->nullable();
            $table->string('commercial_register', 30)->nullable();
            $table->string('tag1', 60)->nullable();                          // DName1..4
            $table->string('tag2', 60)->nullable();
            $table->string('tag3', 60)->nullable();
            $table->string('tag4', 60)->nullable();
            $table->unsignedInteger('area_id')->nullable();
            $table->string('street', 60)->nullable();
            $table->string('route', 60)->nullable();
            $table->unsignedInteger('salesman_account_id')->nullable();      // Group
            $table->unsignedSmallInteger('cost_center_id')->nullable();
            $table->unsignedSmallInteger('linked_store_id')->nullable();
            $table->unsignedSmallInteger('invoice_book_id')->nullable();
            $table->decimal('expenses_percent', 8, 4)->default(0);
            $table->decimal('depreciation_rate', 8, 4)->default(0);          // DoomRate
            $table->unsignedInteger('depreciation_account_id')->nullable();  // DoomAcc
            $table->decimal('depreciation_opening', 18, 4)->default(0);      // DoomBegin
            $table->decimal('reconcile_balance', 18, 4)->nullable();         // RasOk
            $table->date('reconcile_date')->nullable();                      // DateOk
            $table->decimal('balance', 18, 4)->default(0);                   // Ras (يُحدَّث آنياً)
            $table->string('notes', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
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
