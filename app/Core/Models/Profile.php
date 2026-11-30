<?php

namespace App\Core\Models;

use App\Modules\Finance\Models\Expense;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Modelo que representa um perfil de usuário do casal (estilo Netflix).
 *
 * @property int $id
 * @property string $name Nome exibido na tela de seleção e etiquetas
 * @property string|null $avatar_path Caminho relativo da foto enviada no disco 'public'
 * @property string $badge_color Código hexadecimal da cor de identificação do perfil
 * @property-read string $avatar_url
 */
class Profile extends Model
{
    protected $fillable = [
        'name',
        'avatar_path',
        'badge_color',
    ];

    /**
     * Relacionamento: despesas vinculadas individualmente a este perfil.
     * Despesas compartilhadas da casa possuem profile_id = null.
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'profile_id');
    }

    /**
     * Accessor ($profile->avatar_url): retorna a URL pública da foto enviada
     * ou gera um avatar dinâmico via UI Avatars com as iniciais e a cor do perfil.
     */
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