<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * زيارات المندوبين (Visits) وتصاميم الطباعة (CShowBill / CReceipt): عناصر الفاتورة والإيصال
 * بمواقعها بالمليمتر على الورقة، يحركها المستخدم في مصمم الطباعة.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salesman_visits', function (Blueprint $table) {
            $table->increments('id');
            $table->date('date')->index();
            $table->time('time_in')->nullable();
            $table->time('time_out')->nullable();
            $table->unsignedInteger('salesman_account_id')->index();      // المندوب
            $table->unsignedInteger('account_id')->nullable()->index();    // الزبون
            $table->unsignedInteger('area_id')->nullable();
            $table->unsignedTinyInteger('purpose')->default(0);           // SalesmanVisit::PURPOSES
            $table->unsignedTinyInteger('result')->default(0);            // SalesmanVisit::RESULTS
            $table->unsignedInteger('invoice_id')->nullable();
            $table->decimal('collected', 18, 4)->default(0);              // المبلغ المحصّل
            $table->date('next_visit')->nullable();
            $table->string('notes', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('print_templates', function (Blueprint $table) {
            $table->increments('id');
            $table->string('doc_type', 20);                               // invoice / voucher
            $table->unsignedSmallInteger('invoice_type_id')->nullable();  // لتصميم فواتير معيّن، أو لكل التصاميم
            $table->string('name', 100);
            $table->decimal('width_mm', 8, 2)->default(210);
            $table->decimal('height_mm', 8, 2)->default(297);
            $table->boolean('is_active')->default(false);
            $table->json('elements');
            $table->timestamps();
        });

        BakTable::sync('salesman_visits');
        BakTable::sync('print_templates');
    }

    public function down(): void
    {
        BakTable::drop('print_templates');
        BakTable::drop('salesman_visits');
        Schema::dropIfExists('print_templates');
        Schema::dropIfExists('salesman_visits');
    }
};
