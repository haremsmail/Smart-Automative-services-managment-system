<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** یەک خاڵی پشکنین (وەک: تایەی پێشەوەی ڕاست، ڕۆنی بزوێنەر...) */
class InspectionItem extends Model
{
    /** دۆخ ← ڕەنگی تابلێت */
    public const CONDITIONS = [
        'pending' => ['label' => 'نەپشکنراوە', 'emoji' => '⚪', 'color' => 'slate'],
        'good' => ['label' => 'باشە', 'emoji' => '🟢', 'color' => 'emerald'],
        'fair' => ['label' => 'ئاگاداربە، بەم زووانە', 'emoji' => '🟡', 'color' => 'amber'],
        'poor' => ['label' => 'پێویستی بە چاککردنە', 'emoji' => '🔴', 'color' => 'rose'],
    ];

    protected $fillable = [
        'inspection_id', 'template_item_id', 'category', 'sort_order', 'name', 'condition', 'measured_value', 'notes',
    ];

    public function conditionLabel(): string
    {
        return __(self::CONDITIONS[$this->condition]['label'] ?? $this->condition);
    }

    public function emoji(): string
    {
        return self::CONDITIONS[$this->condition]['emoji'] ?? '⚪';
    }

    public function needsAttention(): bool
    {
        return in_array($this->condition, ['fair', 'poor'], true);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function templateItem(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplateItem::class, 'template_item_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(InspectionMedia::class);
    }
}
