<?php

namespace App\Core\Models;

use App\Modules\Finance\Models\Expense;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Profile extends Model
{
    protected $fillable = [
        'name',
        'avatar_path',
        'badge_color',
    ];

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'profile_id');
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->avatar_path && Storage::disk('public')->exists($this->avatar_path)) {
            return Storage::url($this->avatar_path);
        }

        $name = urlencode($this->name);
        $bg = ltrim($this->badge_color, '#');
        return "https://ui-avatars.com/api/?name={$name}&background={$bg}&color=fff&size=256&bold=true";
    }
}