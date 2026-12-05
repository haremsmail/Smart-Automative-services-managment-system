<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M6 🔧 فەرمانی کار و چاودێری وەستاکان + M7 📦 کۆگای زیرەک
 * خشتە سەرەکییەکان لە سەرەتای پڕۆژەوە هەبوون؛ ئەمە تەنها ئەو خانانە زیاد دەکات کە پێویستن.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- M6
        Schema::table('work_orders', function (Blueprint $table) {
            $table->foreignId('estimate_id')->nullable()->after('appointment_id')->constrained('estimates')->nullOnDelete();
            $table->foreignId('inspection_id')->nullable()->after('estimate_id')->constrained('inspections')->nullOnDelete();
            $table->dateTime('started_at')->nullable()->after('promised_at');
            $table->dateTime('ready_at')->nullable()->after('started_at');      // QC تێپەڕی ← ئامادەیە
            $table->dateTime('delivered_at')->nullable()->after('ready_at');    // دراوەتەوە بە کڕیار
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->foreignId('estimate_line_id')->nullable()->after('service_id')->constrained('estimate_lines')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0)->after('estimate_line_id');
            $table->dateTime('started_at')->nullable()->after('status');
            $table->unsignedInteger('actual_minutes')->default(0)->after('started_at'); // کۆی کاتی ڕاستەقینە
        });

        Schema::table('job_time_logs', function (Blueprint $table) {
            $table->string('pause_reason', 30)->nullable()->after('duration_minutes'); // part, break, other_job, other
        });

        Schema::table('qc_checks', function (Blueprint $table) {
            $table->json('items')->nullable()->after('passed');  // {"road_test": true, "clean": true, ...}
        });

        // پارچەکانی هەر Job Card (پەیوەندی M6 ↔ M7)
        Schema::create('job_card_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained('job_cards')->cascadeOnDelete();
            $table->foreignId('part_id')->constrained('parts');
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->decimal('quantity', 10, 2);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 🤖 گفتوگۆی یاریدەدەری AI بۆ هەر Job Card
        Schema::create('copilot_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained('job_cards')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role', 10);   // user | assistant
            $table->text('content');
            $table->timestamps();
        });

        // ---------------------------------------------------------------- M7
        Schema::table('parts', function (Blueprint $table) {
            $table->foreignId('preferred_supplier_id')->nullable()->after('category_id')->constrained('suppliers')->nullOnDelete();
            $table->string('brand', 80)->nullable()->after('name');
            $table->string('image_path')->nullable()->after('description');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->unsignedSmallInteger('lead_time_days')->default(3)->after('payment_terms'); // چەند ڕۆژ دەخایەنێت تا دەگات
        });

        Schema::table('stock_levels', function (Blueprint $table) {
            $table->index(['warehouse_id', 'bin_location']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index(['part_id', 'movement_type', 'created_at']); // بۆ حسابکردنی خێرای بەکارهێنان
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $t) => $t->dropIndex(['part_id', 'movement_type', 'created_at']));
        Schema::table('stock_levels', fn (Blueprint $t) => $t->dropIndex(['warehouse_id', 'bin_location']));
        Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn('lead_time_days'));
        Schema::table('parts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('preferred_supplier_id');
            $t->dropColumn(['brand', 'image_path']);
        });
        Schema::dropIfExists('copilot_messages');
        Schema::dropIfExists('job_card_parts');
        Schema::table('qc_checks', fn (Blueprint $t) => $t->dropColumn('items'));
        Schema::table('job_time_logs', fn (Blueprint $t) => $t->dropColumn('pause_reason'));
        Schema::table('job_cards', function (Blueprint $t) {
            $t->dropConstrainedForeignId('estimate_line_id');
            $t->dropColumn(['sort_order', 'started_at', 'actual_minutes']);
        });
        Schema::table('work_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('estimate_id');
            $t->dropConstrainedForeignId('inspection_id');
            $t->dropColumn(['started_at', 'ready_at', 'delivered_at']);
        });
    }
};
