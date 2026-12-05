<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 🔗 پارچەیەک کە لە Job Cardـێکدا بەکارهات (لە کۆگا دەردەچێت) */
class JobCardPart extends Model
{
    protected $fillable = ['job_card_id', 'part_id', 'warehouse_id', 'quantity', 'unit_price', 'issued_by'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2'];
    }

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
