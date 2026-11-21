<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المرحلة 3: القيود (DAYH/Day) وسندات الديون (DeptH/Dept).
 * قاعدة النظام المرجعي: كل سطر مبلغ واحد بإشارة (+ مدين / − دائن) مع الحساب المقابل.
 */
return new class extends Migration
{
    private const AUDITED = ['journals', 'journal_lines', 'papers', 'paper_lines'];

    public function up(): void
    {
        Schema::create('journals', function (Blueprint $table) {
            $table->increments('id');                                        // DayH.Num
            $table->unsignedTinyInteger('kind')->index();                    // Journal::KINDS
            $table->unsignedInteger('serial_no');                            // المسلسل ضمن النوع
            $table->string('doc_no', 30)->nullable();                        // رقم الوثيقة اليدوي
            $table->date('date')->index();
            $table->unsignedInteger('account_id')->nullable();               // الحساب في الإيصال/الأمر
            $table->unsignedInteger('cash_account_id')->nullable();          // الصندوق في الإيصالات واليومية
            $table->decimal('amount', 18, 4)->default(0);                    // مجموع السند بعملته
            $table->unsignedSmallInteger('currency_id')->default(1);
            $table->decimal('rate', 18, 6)->default(1);
            $table->unsignedSmallInteger('cost_center_id')->nullable();      // ProNum
            $table->string('person_name', 100)->nullable();                  // المستلم / الدافع
            $table->string('cheque_no', 30)->nullable();                     // Cheque
            $table->string('notes', 255)->nullable();
            $table->string('source_type', 30)->nullable();                   // invoice / paper / paper_line...
            $table->unsignedInteger('source_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'serial_no']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('journal_id')->index();
            $table->unsignedSmallInteger('line_no');
            $table->unsignedInteger('account_id')->index();                  // AccNum
            $table->unsignedInteger('contra_account_id')->nullable();        // AccNum2
            $table->decimal('amount', 18, 4);                                // Cash: + مدين / − دائن بعملة السطر
            $table->decimal('amount_local', 18, 4);                          // بالعملة المحلية
            $table->unsignedSmallInteger('currency_id')->default(1);
            $table->decimal('rate', 18, 6)->default(1);
            $table->string('notes', 255)->nullable();                        // Remark
            $table->unsignedSmallInteger('cost_center_id')->nullable();
            $table->boolean('is_reconciled')->default(false);
            $table->timestamps();
        });

        Schema::create('papers', function (Blueprint $table) {
            $table->increments('id');                                        // DeptH.Num
            $table->unsignedTinyInteger('kind');                             // 0 أوراق قبض، 1 أوراق دفع، 2 شيكات قبض، 3 شيكات دفع
            $table->unsignedInteger('serial_no');
            $table->date('date');
            $table->unsignedInteger('account_id');                           // الزبون / المورد
            $table->unsignedInteger('papers_account_id');                    // حساب السندات
            $table->unsignedSmallInteger('cost_center_id')->nullable();
            $table->unsignedSmallInteger('currency_id')->default(1);
            $table->decimal('rate', 18, 6)->default(1);
            $table->decimal('total', 18, 4)->default(0);
            $table->string('guarantor', 100)->nullable();                    // الكفيل
            $table->string('notes', 255)->nullable();
            $table->unsignedInteger('journal_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'serial_no']);
        });

        Schema::create('paper_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('paper_id')->index();
            $table->unsignedSmallInteger('line_no');
            $table->string('number', 30)->nullable();                        // رقم الورقة / الشيك
            $table->string('bank', 100)->nullable();
            $table->decimal('amount', 18, 4);
            $table->date('due_date')->index();                               // الاستحقاق
            $table->string('notes', 255)->nullable();
            $table->unsignedTinyInteger('status')->default(0);               // 0 قائم، 1 مسدد، 2 مرتجع
            $table->date('settled_at')->nullable();
            $table->unsignedInteger('settle_cash_account_id')->nullable();
            $table->decimal('commission', 18, 4)->default(0);
            $table->unsignedInteger('commission_account_id')->nullable();
            $table->unsignedInteger('settle_journal_id')->nullable();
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
