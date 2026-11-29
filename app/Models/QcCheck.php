<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ✅ پشکنینی کوالیتی (QC) پێش ڕادەستکردنەوەی ئۆتۆمبێل */
class QcCheck extends Model
{
    /** لیستی پشکنینی کوالیتی */
    public const CHECKLIST = [
        'jobs_done' => 'هەموو کارە پەسەندکراوەکان کراون',
        'road_test' => 'تاقیکردنەوەی شەقام (Road test)',
        'no_leaks' => 'هیچ دڵۆپەیەک نییە (ڕۆن، ئاو، بەنزین)',
        'no_warning_lights' => 'هیچ گڵۆپێکی ئاگاداری داگیرساو نییە',
        'tight' => 'هەموو بورغی و تایەکان قایم کراون',
        'clean' => 'ئۆتۆمبێل پاکە (ناوەوە و دەرەوە)',
        'old_parts' => 'پارچە کۆنەکان ئامادەن بۆ کڕیار',
    ];

    protected $fillable = [
        'work_order_id', 'inspector_id', 'road_test_done', 'passed', 'items',
        'findings', 'notes', 'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'road_test_done' => 'boolean',
            'passed' => 'boolean',
            'items' => 'array',
            'checked_at' => 'datetime',
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }
}
