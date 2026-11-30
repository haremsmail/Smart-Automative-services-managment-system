<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 💵 پارەدان: کاش، کارت، یان پارەی ئەلیکترۆنی (FIB / FastPay / ZainCash) */
class Payment extends Model
{
    /** 'needs_ref' = ژمارەی مامەڵە پێویستە (بۆ پشکنینی دواتر) */
    public const METHODS = [
        'cash' => ['label' => 'کاش', 'icon' => '💵', 'needs_ref' => false],
        'card' => ['label' => 'کارت (POS)', 'icon' => '💳', 'needs_ref' => true],
        'fib' => ['label' => 'FIB', 'icon' => '📱', 'needs_ref' => true],
        'fastpay' => ['label' => 'FastPay', 'icon' => '📱', 'needs_ref' => true],
        'zaincash' => ['label' => 'ZainCash', 'icon' => '📱', 'needs_ref' => true],
        'transfer' => ['label' => 'گواستنەوەی بانکی', 'icon' => '🏦', 'needs_ref' => true],
    ];

    protected $fillable = [
        'invoice_id', 'pos_session_id', 'payment_method', 'amount', 'tendered', 'change_given',
        'reference_no', 'received_by', 'paid_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'tendered' => 'decimal:2',
            'change_given' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public static function methodLabel(string $method): string
    {
        $m = self::METHODS[$method] ?? null;

        return $m ? $m['icon'].' '.__($m['label']) : $method;
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
