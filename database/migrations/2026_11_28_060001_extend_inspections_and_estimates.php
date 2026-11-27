<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M4 🔍 پشکنینی دیجیتاڵی + M5 💬 ڕاوێژکاری و پەسەندکردن
 * خشتەکان لە سەرەتای پڕۆژەوە هەبوون؛ ئەم migration ە تەنها ئەو خانانە زیاد دەکات کە پێویستن.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->string('reference', 20)->nullable()->unique()->after('id');          // INS-00001
            $table->foreignId('branch_id')->nullable()->after('vehicle_id')->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->after('branch_id')->constrained('customers')->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->after('customer_id')->constrained('appointments')->nullOnDelete();
            $table->unsignedTinyInteger('health_score')->nullable()->after('summary');   // 0–100
        });

        Schema::table('inspection_items', function (Blueprint $table) {
            $table->string('category', 60)->nullable()->after('template_item_id');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('category');
        });

        Schema::table('inspection_media', function (Blueprint $table) {
            // 🤖 ئەنجامی شیکردنەوەی وێنە بە AI
            $table->string('ai_status', 20)->nullable()->after('caption');     // done, failed, not_configured
            $table->string('ai_condition', 15)->nullable()->after('ai_status'); // good, fair, poor
            $table->json('ai_result')->nullable()->after('ai_condition');
        });

        Schema::table('estimates', function (Blueprint $table) {
            $table->foreignId('branch_id')->nullable()->after('vehicle_id')->constrained('branches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->after('branch_id')->constrained('users')->nullOnDelete();
            $table->dateTime('sent_at')->nullable()->after('customer_ip');
            $table->string('sent_via', 20)->nullable()->after('sent_at');      // whatsapp, sms, app
            $table->dateTime('viewed_at')->nullable()->after('sent_via');
            $table->dateTime('decided_at')->nullable()->after('approved_at');
        });

        Schema::table('estimate_lines', function (Blueprint $table) {
            $table->foreignId('inspection_item_id')->nullable()->after('part_id')->constrained('inspection_items')->nullOnDelete();
            $table->decimal('estimated_hours', 6, 2)->nullable()->after('quantity'); // ⏱️ خەمڵاندنی کات
            $table->string('priority', 15)->default('recommended')->after('estimated_hours'); // urgent, recommended
        });
    }

    public function down(): void
    {
        Schema::table('estimate_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inspection_item_id');
            $table->dropColumn(['estimated_hours', 'priority']);
        });
        Schema::table('estimates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['sent_at', 'sent_via', 'viewed_at', 'decided_at']);
        });
        Schema::table('inspection_media', function (Blueprint $table) {
            $table->dropColumn(['ai_status', 'ai_condition', 'ai_result']);
        });
        Schema::table('inspection_items', function (Blueprint $table) {
            $table->dropColumn(['category', 'sort_order']);
        });
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('customer_id');
            $table->dropConstrainedForeignId('appointment_id');
            $table->dropColumn(['reference', 'health_score']);
        });
    }
};
