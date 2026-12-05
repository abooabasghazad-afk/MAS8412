<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** درخواست نوبت صحبت / بالا بردن دست در حالت کلاس و هم‌اندیشی. */
class HandRaiseRequest extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'room_id' => 'integer',
        'speaker_id' => 'integer',
        'created_at_ms' => 'integer',
        'resolved_at_ms' => 'integer',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function speaker(): BelongsTo
    {
        return $this->belongsTo(Speaker::class, 'speaker_id');
    }
}
