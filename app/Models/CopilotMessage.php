<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 🤖 پەیامێک لە گفتوگۆی وەستا لەگەڵ یاریدەدەری AI */
class CopilotMessage extends Model
{
    protected $fillable = ['job_card_id', 'user_id', 'role', 'content'];

    public function jobCard(): BelongsTo
    {
        return $this->belongsTo(JobCard::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
