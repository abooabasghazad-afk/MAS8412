<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** گفتگوی پشتیبانی بین یک کاربر و مدیر سایت. */
class SupportThread extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'user_id' => 'integer',
        'assigned_admin_id' => 'integer',
        'user_unread_count' => 'integer',
        'admin_unread_count' => 'integer',
        'last_message_at_ms' => 'integer',
        'closed_at_ms' => 'integer',
        'created_at_ms' => 'integer',
        'updated_at_ms' => 'integer',
        'version' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'thread_id')->orderBy('id');
    }
}
