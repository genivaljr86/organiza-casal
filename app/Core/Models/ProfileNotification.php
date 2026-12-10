<?php

namespace App\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileNotification extends Model
{
    protected $table = 'profile_notifications';

    protected $fillable = [
        'profile_id',
        'dedupe_key',
        'channel_source',
        'type',
        'title',
        'body',
        'action_url',
        'payload',
        'seen_at',
        'read_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'seen_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}