<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\Profile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expense extends Model
{
    protected $table = 'finance_expenses';

    protected $fillable = [
        'profile_id',
        'title',
        'category',
        'type',
        'base_amount',
        'total_installments',
        'due_day',
        'start_date',
        'is_active',
        'is_simulation',
        'notes',
    ];

    protected $casts = [
        'base_amount' => 'decimal:2',
        'start_date' => 'date',
        'is_active' => 'boolean',
        'is_simulation' => 'boolean',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class, 'expense_id');
    }

    // Helper visual para saber o dono (ou "Casa" se for compartilhada)
    public function getOwnerNameAttribute(): string
    {
        return $this->profile ? $this->profile->name : 'Casa';
    }

    public function getOwnerColorAttribute(): string
    {
        return $this->profile ? $this->profile->badge_color : '#10b981'; // Verde esmeralda para "Casa"
    }
}