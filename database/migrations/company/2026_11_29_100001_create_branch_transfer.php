<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * المرحلة 8: نقل الحركة من فرع وإليه (Transuction في النظام المرجعي).
 * - transfer_log: سجل كل تصدير واستيراد.
 * - transfer_links: كل مستند استُورد ومقابله هنا، فلا يتكرر استيراد الملف نفسه.
 * - transfer_exports: المستندات التي صُدِّرت، لتصدير الجديد فقط في المرة التالية.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_log', function (Blueprint $table) {
            $table->increments('id');
            $table->string('direction', 3);                         // out / in
            $table->string('file_name', 150);
            $table->string('source_db', 64)->nullable();             // قاعدة الفرع المصدر
            $table->string('source_name', 150)->nullable();          // اسم الشركة/الفرع المصدر
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->json('counts')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('transfer_links', function (Blueprint $table) {
            $table->increments('id');
            $table->string('source_db', 64);
            $table->string('doc_type', 10);                          // invoice / journal
            $table->unsignedInteger('source_id');
            $table->unsignedInteger('local_id');
            $table->unsignedInteger('log_id')->nullable();
            $table->timestamps();
            $table->unique(['source_db', 'doc_type', 'source_id']);
        });

        Schema::create('transfer_exports', function (Blueprint $table) {
            $table->string('doc_type', 10);
            $table->unsignedInteger('doc_id');
            $table->unsignedInteger('log_id');
            $table->timestamp('exported_at')->nullable();
            $table->primary(['doc_type', 'doc_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_exports');
        Schema::dropIfExists('transfer_links');
        Schema::dropIfExists('transfer_log');
    }
};
