<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomAttendance extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'first_seen_ms' => 'integer',
        'last_seen_ms' => 'integer',
    ];
}
