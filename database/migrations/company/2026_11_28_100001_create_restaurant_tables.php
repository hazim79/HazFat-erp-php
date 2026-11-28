<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المرحلة 7: المطاعم. الطلب (صالة/سفري/توصيل) بأسطره وإضافاته يمر بأقسام المطبخ،
 * ثم يُدفع في وردية الكاشير فيصير فاتورة بيع عادية (والوجبة تُفكَّك إلى مكوّناتها).
 */
return new class extends Migration
{
    private const AUDITED = ['halls', 'dining_tables', 'kitchen_stations', 'modifiers', 'drivers', 'restaurant_orders', 'restaurant_order_lines'];

    public function up(): void
    {
        Schema::create('halls', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->unsignedSmallInteger('hall_id')->index();
            $table->string('name', 30);
            $table->unsignedTinyInteger('seats')->default(4);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('kitchen_stations', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 60);                                   // المشويات، الباردة، المشروبات...
            $table->string('output', 10)->default('screen');              // screen / printer / both
            $table->timestamps();
        });

        Schema::create('modifiers', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 60);                                   // بدون بصل، جبن إضافي...
            $table->decimal('price', 18, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('item_modifiers', function (Blueprint $table) {
            $table->unsignedInteger('item_id');
            $table->unsignedSmallInteger('modifier_id');
            $table->primary(['item_id', 'modifier_id']);
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('name', 60);
            $table->string('phone', 30)->nullable();
            $table->unsignedInteger('account_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('items', function (Blueprint $table) {
            $table->unsignedSmallInteger('kitchen_station_id')->nullable()->after('category_id');
        });

        Schema::create('restaurant_orders', function (Blueprint $table) {
            $table->increments('id');
            $table->date('date')->index();
            $table->unsignedInteger('order_no');                          // مسلسل يومي
            $table->string('type', 10);                                   // dine_in / takeaway / delivery
            $table->unsignedSmallInteger('table_id')->nullable()->index();
            $table->unsignedTinyInteger('guests')->nullable();
            $table->unsignedBigInteger('waiter_id')->nullable();
            $table->string('status', 10)->default('open')->index();       // open / paid / cancelled
            $table->unsignedInteger('account_id')->nullable();            // زبون التوصيل (اختياري)
            $table->string('customer_name', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address', 255)->nullable();
            $table->unsignedInteger('area_id')->nullable();
            $table->unsignedSmallInteger('driver_id')->nullable();
            $table->string('delivery_status', 10)->nullable();            // pending / out / delivered
            $table->decimal('delivery_fee', 18, 4)->default(0);
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->dateTime('out_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->unsignedInteger('invoice_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $table->unique(['date', 'order_no']);
        });

        Schema::create('restaurant_order_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('order_id')->index();
            $table->unsignedInteger('item_id');
            $table->unsignedTinyInteger('unit_no')->default(1);
            $table->decimal('qty', 18, 3);
            $table->decimal('price', 18, 4);
            $table->json('modifiers')->nullable();                        // [{id, name, price}]
            $table->decimal('modifiers_price', 18, 4)->default(0);
            $table->string('notes', 150)->nullable();
            $table->unsignedSmallInteger('station_id')->nullable()->index();
            $table->string('status', 10)->default('new')->index();        // new / sent / preparing / ready / served / void
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('ready_at')->nullable();
            $table->string('void_reason', 150)->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('restaurant_order_id')->nullable()->after('loyalty_card_id');
        });

        foreach (self::AUDITED as $table) {
            BakTable::sync($table);
        }
        BakTable::sync('items');
        BakTable::sync('invoices');
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('restaurant_order_id'));
        Schema::table('items', fn (Blueprint $t) => $t->dropColumn('kitchen_station_id'));
        BakTable::sync('invoices');
        BakTable::sync('items');
        foreach (array_reverse(self::AUDITED) as $table) {
            BakTable::drop($table);
        }
        foreach (['restaurant_order_lines', 'restaurant_orders', 'drivers', 'item_modifiers', 'modifiers', 'kitchen_stations', 'dining_tables', 'halls'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
