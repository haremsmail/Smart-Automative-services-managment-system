<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🔔 ئاگادارکردنەوەی Push (Firebase Cloud Messaging)
 *
 *  device_tokens: «ناونیشانی» هەر مۆبایلێک کە Firebase پێی دەدات. کڕیارێک دەتوانێت چەند مۆبایلێکی هەبێت.
 *  customer_notifications.type / ref_id: کاتێک کڕیار سەر ئاگادارکردنەوەکە دادەگرێت، ئەپ دەزانێت کام شاشە بکاتەوە.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('token', 255)->unique();
            $table->string('platform', 20)->default('android'); // android | ios
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::table('customer_notifications', function (Blueprint $table) {
            $table->string('type', 30)->nullable()->after('channel');           // estimate, inspection, repair_request, work_order, invoice, appointment
            $table->unsignedBigInteger('ref_id')->nullable()->after('type');   // ID ی ئەو شتەی ئاگادارکردنەوەکە دەربارەیەتی
            $table->timestamp('pushed_at')->nullable()->after('sent_at');      // کەی بە Firebase نێردرا
        });
    }

    public function down(): void
    {
        Schema::table('customer_notifications', fn (Blueprint $t) => $t->dropColumn(['type', 'ref_id', 'pushed_at']));
        Schema::dropIfExists('device_tokens');
    }
};
