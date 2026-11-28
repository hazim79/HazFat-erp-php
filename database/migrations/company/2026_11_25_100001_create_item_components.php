<?php

use App\Support\Bak\BakTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مكوّنات المادة المجمّعة والوجبة: كل مادة يقدمها المطعم أو تُباع مجمّعة تُفكَّك إلى موادها الأصلية
 * وكمياتها، فيُخرج البيع المكوّنات من المستودع وتُحسب كلفتها الحقيقية.
 * وأسطر المكوّنات في الفاتورة ترتبط بسطر المادة المجمّعة (parent_line_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_components', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('item_id')->index();              // المادة المجمّعة أو الوجبة
            $table->unsignedSmallInteger('line_no');
            $table->unsignedInteger('component_item_id')->index();    // المادة الأصلية
            $table->unsignedTinyInteger('unit_no')->default(1);
            $table->decimal('qty', 18, 6);                            // الكمية لكل وحدة أساسية من المادة المجمّعة
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
        BakTable::sync('item_components');

        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->unsignedInteger('parent_line_id')->nullable()->index()->after('invoice_id');
        });
        BakTable::sync('invoice_lines');
    }

    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $table) {
            $table->dropColumn('parent_line_id');
        });
        BakTable::sync('invoice_lines');
        BakTable::drop('item_components');
        Schema::dropIfExists('item_components');
    }
};
