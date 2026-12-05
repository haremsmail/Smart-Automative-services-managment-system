<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 📡 شوێنی ڕاستەوخۆی وەستا (Live Tracking)
 * کاتێک وەستا لە ڕێگادایە، تەلەفۆنەکەی هەر چەند چرکەیەک شوێنی خۆی دەنێرێت.
 * کڕیار لە ئەپەکەدا دەیبینێت کە وەستا لە کوێیە و چەند دوورە.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_requests', function (Blueprint $table) {
            $table->decimal('technician_latitude', 10, 7)->nullable()->after('technician_id');
            $table->decimal('technician_longitude', 10, 7)->nullable()->after('technician_latitude');
            $table->dateTime('technician_location_at')->nullable()->after('technician_longitude'); // کەی نوێ بووەوە
        });
    }

    public function down(): void
    {
        Schema::table('repair_requests', function (Blueprint $table) {
            $table->dropColumn(['technician_latitude', 'technician_longitude', 'technician_location_at']);
        });
    }
};
