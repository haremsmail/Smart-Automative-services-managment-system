<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Laravel Sanctum: کلیلەکانی چوونەژوورەوەی ئەپی مۆبایل (Token).
 * هەر جارێک کڕیار لە ئەپەوە دێتە ژوورەوە، ڕیزێک لێرە دروست دەبێت.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');                 // خاوەنی کلیلەکە (User)
            $table->text('name');                        // ناوی ئامێر: «Galaxy S24»
            $table->string('token', 64)->unique();       // کلیلەکە (hash کراو)
            $table->text('abilities')->nullable();       // دەسەڵاتەکانی کلیل
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
