<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ئەپی کڕیار (Customer App API):
 * - کڕیار بە ژمارەی تەلەفۆن تۆمار دەکات، بۆیە ئیمەیڵی users دەکرێت بەتاڵ بێت
 * - 📍 شوێنی کڕیار و لقەکان (بۆ حسابکردنی دووری)
 * - 🚨 داواکاری چاککردنەوە: ئۆتۆمبێل لە شوێنێک تێکچووە، گەراج یارمەتی دەنێرێت
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
        });

        Schema::table('branches', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('address');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
        });

        Schema::create('repair_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->nullable()->unique();      // RR-00001
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('vehicle_id')->constrained('vehicles');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();   // نزیکترین لق
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete(); // وەستای نێردراو
            $table->string('issue_type', 30);                           // battery, flat_tire, ...
            $table->text('description')->nullable();
            $table->decimal('latitude', 10, 7);                         // 📍 شوێنی ئۆتۆمبێل
            $table->decimal('longitude', 10, 7);
            $table->string('location_note', 255)->nullable();           // «نزیک پردی ...»
            $table->decimal('distance_km', 8, 2)->nullable();           // دووری لە لقەوە
            $table->string('status', 20)->default('pending')->index();
            $table->string('cancel_reason', 255)->nullable();
            $table->text('resolution_notes')->nullable();               // چی کرا
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('dispatched_at')->nullable();
            $table->dateTime('arrived_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete(); // ڕاوێژکار
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_requests');

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });
    }
};
