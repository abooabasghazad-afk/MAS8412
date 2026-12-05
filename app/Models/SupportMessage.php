<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** پیام داخل یک گفتگوی پشتیبانی. */
class SupportMessage extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'thread_id' => 'integer',
        'sender_user_id' => 'integer',
        'created_at_ms' => 'integer',
        'read_at_ms' => 'integer',
    ];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(SupportThread::class, 'thread_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
