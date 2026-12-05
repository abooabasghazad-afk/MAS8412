<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** یادداشت/نکتهٔ جلسه (به‌ویژه حالت هم‌اندیشی). */
class RoomNote extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'room_id' => 'integer',
        'speaker_id' => 'integer',
        'author_user_id' => 'integer',
        'is_pinned' => 'boolean',
        'created_at_ms' => 'integer',
        'updated_at_ms' => 'integer',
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
