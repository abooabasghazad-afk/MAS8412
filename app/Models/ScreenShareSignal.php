<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScreenShareSignal extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'viewer_key' => 'string',
        'created_at_ms' => 'integer',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ScreenShareSession::class, 'session_id');
    }
}
