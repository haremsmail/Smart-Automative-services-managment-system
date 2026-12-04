<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 💵 M12 پاداشتی (کۆمسیۆنی) دراو بە وەستایەک. هەر پارەدانێک خەرجییەکیش (Expense) تۆمار دەکات. */
class CommissionPayout extends Model
{
    protected $fillable = [
        'technician_id', 'labor_total', 'amount', 'jobs_count', 'period_from', 'period_to',
        'expense_id', 'paid_by', 'paid_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'labor_total' => 'decimal:2',
            'amount' => 'decimal:2',
            'period_from' => 'date',
            'period_to' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(JobCard::class);
    }
}
