<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * المرحلة 6: نقاط البيع. كل فاتورة كاشير فاتورة بيع عادية (النوع 0، أو مردود 2) تُرحَّل وتُخرج المواد،
 * مع ورديات الصندوق ووسائل الدفع المتعددة وتعليق الفواتير وبطاقات الولاء.
 */
return new class extends Migration
{
    private const AUDITED = ['payment_methods', 'pos_terminals', 'pos_shifts', 'invoice_payments', 'loyalty_cards'];

    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 60);
            $table->string('kind', 10);                                   // cash / card / transfer / credit / points
            $table->unsignedInteger('account_id')->nullable();            // حساب الوسيلة (فارغ للنقد = صندوق نقطة البيع)
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('pos_terminals', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 60);
            $table->unsignedSmallInteger('invoice_type_id')->default(1);
            $table->unsignedSmallInteger('store_id')->default(1);
            $table->unsignedInteger('cash_account_id');                   // صندوق نقطة البيع
            $table->unsignedSmallInteger('book_id')->default(1);
            $table->unsignedTinyInteger('price_level')->default(3);       // سعر المفرق
            $table->unsignedInteger('default_account_id')->nullable();    // زبون نقدي افتراضي (اختياري)
            $table->json('favorites')->nullable();                        // أزرار المواد المفضلة
            $table->string('scale_prefix', 4)->nullable();                // باركود الميزان: البادئة
            $table->unsignedTinyInteger('scale_item_digits')->default(5);
            $table->unsignedTinyInteger('scale_value_digits')->default(5);
            $table->string('scale_value_type', 6)->default('weight');     // weight (÷1000) / price
            $table->string('receipt_paper', 6)->default('80mm');
            $table->boolean('auto_print')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pos_shifts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('terminal_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->dateTime('opened_at');
            $table->decimal('opening_cash', 18, 4)->default(0);          // النقد الافتتاحي في الدرج
            $table->dateTime('closed_at')->nullable();
            $table->decimal('expected_cash', 18, 4)->nullable();
            $table->decimal('counted_cash', 18, 4)->nullable();           // النقد المعدود عند الإغلاق
            $table->decimal('difference', 18, 4)->nullable();             // + زيادة / − عجز
            $table->unsignedInteger('difference_journal_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('invoice_id')->index();
            $table->unsignedSmallInteger('payment_method_id');
            $table->unsignedInteger('account_id')->nullable();            // الحساب المستخدم وقت الدفع
            $table->decimal('amount', 18, 4);                             // بعملة الفاتورة
            $table->timestamps();
        });

        Schema::create('held_invoices', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('terminal_id')->index();
            $table->unsignedBigInteger('user_id');
            $table->string('label', 60)->nullable();
            $table->json('payload');
            $table->timestamps();
        });

        Schema::create('loyalty_cards', function (Blueprint $table) {
            $table->increments('id');
            $table->string('card_no', 40)->unique();
            $table->string('name', 100);
            $table->string('phone', 30)->nullable();
            $table->unsignedInteger('account_id')->nullable();
            $table->decimal('points', 18, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('card_id')->index();
            $table->unsignedInteger('invoice_id')->nullable()->index();
            $table->date('date');
            $table->decimal('points', 18, 2);                             // + مكتسبة / − مستبدلة
            $table->decimal('amount', 18, 4)->default(0);                 // قيمة الفاتورة أو قيمة الاستبدال
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('pos_shift_id')->nullable()->index()->after('recipe_multiplier');
            $table->unsignedInteger('loyalty_card_id')->nullable()->after('pos_shift_id');
        });

        $now = now();
        DB::table('payment_methods')->insert([
            ['id' => 1, 'name' => 'نقدي', 'kind' => 'cash', 'account_id' => null, 'sort' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'بطاقة مصرفية', 'kind' => 'card', 'account_id' => DB::table('accounts')->where('id', 182)->exists() ? 182 : null, 'sort' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'name' => 'آجل على حساب الزبون', 'kind' => 'credit', 'account_id' => null, 'sort' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 4, 'name' => 'نقاط الولاء', 'kind' => 'points', 'account_id' => null, 'sort' => 4, 'created_at' => $now, 'updated_at' => $now],
        ]);
        if (DB::table('accounts')->where('id', 181)->exists()) {
            DB::table('pos_terminals')->insert(['id' => 1, 'name' => 'الكاشير 1', 'cash_account_id' => 181,
                'favorites' => json_encode([]), 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (self::AUDITED as $table) {
            BakTable::sync($table);
        }
        BakTable::sync('invoices');
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['pos_shift_id', 'loyalty_card_id']);
        });
        BakTable::sync('invoices');
        foreach (array_reverse(self::AUDITED) as $table) {
            BakTable::drop($table);
        }
        foreach (['loyalty_transactions', 'loyalty_cards', 'held_invoices', 'invoice_payments', 'pos_shifts', 'pos_terminals', 'payment_methods'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
