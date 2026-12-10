<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'updated_at_ms' => 'integer',
    ];
}
