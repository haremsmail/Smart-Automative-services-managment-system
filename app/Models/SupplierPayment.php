<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 💸 پارەدان بە دابینکەر */
class SupplierPayment extends Model
{
    public const METHODS = [
        'cash' => 'کاش',
        'transfer' => 'گواستنەوەی بانکی',
        'cheque' => 'چەک',
    ];

    protected $fillable = ['supplier_id', 'amount', 'method', 'reference_no', 'paid_on', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
