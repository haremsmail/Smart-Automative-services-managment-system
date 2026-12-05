<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptLine extends Model
{
    /** هۆکارە ئامادەکراوەکانی ڕەتکردنەوە */
    public const REJECT_REASONS = [
        'damaged' => 'شکاو / زیانمەند',
        'wrong_part' => 'پارچەی هەڵە',
        'counterfeit' => 'ساختە / کوالیتی خراپ',
        'expired' => 'بەسەرچوو',
        'other' => 'هۆکاری تر',
    ];

    protected $fillable = [
        'goods_receipt_id', 'purchase_order_line_id', 'part_id',
        'received_qty', 'accepted_qty', 'rejected_qty', 'reject_reason', 'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'received_qty' => 'decimal:2',
            'accepted_qty' => 'decimal:2',
            'rejected_qty' => 'decimal:2',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }
}
