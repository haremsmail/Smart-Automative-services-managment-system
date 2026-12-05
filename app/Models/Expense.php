<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 💸 M12 خەرجی گەراج (کرێ، کارەبا، مووچە، کۆمسیۆن...) ← بەکاردێت لە ڕاپۆرتی قازانج و زەرەر (P&L) */
class Expense extends Model
{
    public const CATEGORIES = [
        'rent' => 'کرێی شوێن',
        'salaries' => 'مووچە',
        'commissions' => 'کۆمسیۆنی وەستاکان',
        'utilities' => 'کارەبا، ئاو و ئینتەرنێت',
        'fuel' => 'سووتەمەنی و مۆلیدە',
        'equipment' => 'ئامێر و چاککردنەوەی ئامێر',
        'tools' => 'کەرەستە و مادەی بەکارهاتوو',
        'marketing' => 'ڕیکلام',
        'warranty' => 'تێچووی گەرەنتی',
        'other' => 'هی تر',
    ];

    protected $fillable = [
        'branch_id', 'category', 'amount', 'payment_method',
        'vendor', 'notes', 'expense_date', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expense_date' => 'date',
        ];
    }

    public static function categoryLabel(string $key): string
    {
        return __(self::CATEGORIES[$key] ?? $key);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
