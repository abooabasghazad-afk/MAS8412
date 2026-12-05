<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تنظیم سراسری سایت قابل ویرایش از داشبورد مدیر (key-value تایپ‌شده در SiteSettings). */
class SiteSetting extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'updated_at_ms' => 'integer',
        'updated_by' => 'integer',
    ];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
