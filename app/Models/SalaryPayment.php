<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 💵 مووچەی مانگێکی کارمەندێک. هەر پارەدانێک خەرجییەکی «مووچە» ش تۆمار دەکات. */
class SalaryPayment extends Model
{
    protected $fillable = [
        'user_id', 'period', 'base_salary', 'bonus', 'deduction', 'net_amount',
        'payment_method', 'expense_id', 'paid_by', 'paid_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'base_salary' => 'decimal:2',
            'bonus' => 'decimal:2',
            'deduction' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
