<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomVote extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'created_at_ms' => 'integer',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Speaker::class, 'candidate_speaker_id');
    }
}
