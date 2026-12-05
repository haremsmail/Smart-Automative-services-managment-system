<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 📸 وێنە یان 🎥 ڤیدیۆی خاڵێکی پشکنین.
 * فایلەکان لە storage/app/private هەڵدەگیرێن (گشتی نین)، تەنها لە ڕێگەی route ی پارێزراوەوە پیشان دەدرێن.
 */
class InspectionMedia extends Model
{
    protected $table = 'inspection_media';

    protected $fillable = ['inspection_item_id', 'media_type', 'file_path', 'caption', 'ai_status', 'ai_condition', 'ai_result'];

    protected function casts(): array
    {
        return ['ai_result' => 'array'];
    }

    public function isVideo(): bool
    {
        return $this->media_type === 'video';
    }

    /** 🤖 لیستی زیانەکان کە AI دۆزیویەتەوە */
    public function damages(): array
    {
        return $this->ai_result['damages'] ?? [];
    }

    public function inspectionItem(): BelongsTo
    {
        return $this->belongsTo(InspectionItem::class);
    }
}
