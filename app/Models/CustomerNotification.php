<?php

namespace App\Models;

use App\Services\PushService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use function Illuminate\Support\defer;

/**
 * 🔔 ئاگادارکردنەوەی کڕیار (لە ئەپدا دەردەکەوێت).
 * هەر کاتێک دانەیەکی نوێ دروست دەبێت ← بە Firebase (Push) دەنێردرێت بۆ مۆبایلەکەی،
 * تەنانەت ئەگەر ئەپ داخرابێت. ناردنەکە دوای وەڵامی پەڕەکە دەکرێت (defer)، بۆیە ستاف چاوەڕێ ناکات.
 */
class CustomerNotification extends Model
{
    protected $fillable = [
        'customer_id', 'user_id', 'channel', 'type', 'ref_id', 'title', 'body', 'status', 'sent_at', 'pushed_at',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'pushed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(function (CustomerNotification $n) {
            if (app(PushService::class)->enabled()) {
                defer(fn () => app(PushService::class)->notify($n));
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
