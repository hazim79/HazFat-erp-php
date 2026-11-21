<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * قاعدة الشركة: الإعدادات العامة (Configure) والصلاحيات (Management).
 * المستخدمون في القاعدة المركزية، فـ user_id هنا بلا مفتاح أجنبي.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value')->nullable();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('group', 50);
            $table->string('name_ar', 150);
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('user_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'permission_id']);
        });

        Schema::create('user_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->unsignedTinyInteger('security_level')->default(16);     // درجة السرية
            $table->boolean('restrict_to_period')->default(false);          // التقيد بالفترة المحاسبية
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->boolean('allow_backdate')->default(true);               // صلاحية التعديل للخلف
            $table->boolean('enforce_credit_limit')->default(false);        // التقيد بحد الإئتمان الأعظمي
            $table->unsignedInteger('default_account_id')->nullable();
            $table->unsignedInteger('default_cash_account_id')->nullable();
            $table->unsignedSmallInteger('default_store_id')->nullable();
            $table->unsignedSmallInteger('default_cost_center_id')->nullable();
            $table->unsignedSmallInteger('default_book_id')->nullable();
            $table->unsignedTinyInteger('default_price_level')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
        Schema::dropIfExists('user_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('settings');
    }
};
