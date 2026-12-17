<?php

namespace App\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushSubscription extends Model
{
    protected $table = 'push_subscriptions';

    protected $fillable = [
        'profile_id',
        'endpoint',
        'public_key',
        'auth_token',
        'content_encoding',
        'device_label',
        'receive_daily_summary',
        'receive_partner_actions',
    ];

    protected $casts = [
        'receive_daily_summary' => 'boolean',
        'receive_partner_actions' => 'boolean',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }
}