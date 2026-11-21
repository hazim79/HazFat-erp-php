<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * القاعدة المركزية HazFatErp_main (تقابل AccCompany في النظام المرجعي).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();          // رقم الشركة (1، 2، ...)
            $table->string('name', 100);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('company_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('company_id');
            $table->unsignedSmallInteger('fiscal_year');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('db_name', 64)->unique();                // HazFatErp_06_2026
            $table->boolean('is_active')->default(true);
            $table->boolean('is_closed')->default(false);
            $table->string('external_backup_path', 255)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'fiscal_year']);
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->unsignedSmallInteger('company_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['company_id', 'user_id']);
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
        });

        Schema::create('dictionary', function (Blueprint $table) {
            $table->id();
            $table->string('key', 150)->unique();
            $table->string('text_ar', 255);
            $table->string('text_en', 255)->nullable();
        });

        Schema::create('label_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('key', 150)->unique();
            $table->string('custom_ar', 255)->nullable();
            $table->string('custom_en', 255)->nullable();
        });

        Schema::create('workstations', function (Blueprint $table) {
            $table->id();
            $table->string('computer_name', 100)->unique();
            $table->foreignId('last_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workstations');
        Schema::dropIfExists('label_overrides');
        Schema::dropIfExists('dictionary');
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('company_years');
        Schema::dropIfExists('companies');
    }
};
