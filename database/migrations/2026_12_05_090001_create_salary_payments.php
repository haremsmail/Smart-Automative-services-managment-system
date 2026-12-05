<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 💵 مووچەی مانگانەی کارمەندان
 *   users.monthly_salary  ← مووچەی بنەڕەتی هەر کارمەندێک
 *   salary_payments       ← هەر کارمەندێک بۆ هەر مانگێک تەنها یەک جار مووچە وەردەگرێت (unique)
 *                           هەر پارەدانێک خەرجییەکی «مووچە» (Expense) دروست دەکات بۆ قازانج و زیان
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('monthly_salary', 12, 2)->nullable()->after('commission_rate');
        });

        Schema::create('salary_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->char('period', 7);                       // 2026-12
            $table->decimal('base_salary', 12, 2);
            $table->decimal('bonus', 12, 2)->default(0);     // پاداشت
            $table->decimal('deduction', 12, 2)->default(0); // بڕین (غیاب، پێشەکی...)
            $table->decimal('net_amount', 12, 2);            // ئەوەی بە ڕاستی درا
            $table->string('payment_method', 20)->default('cash');
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('paid_by')->constrained('users');
            $table->timestamp('paid_at');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'period']);
            $table->index('period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_payments');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('monthly_salary');
        });
    }
};
