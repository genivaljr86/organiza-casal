<?php

namespace App\Modules\Finance\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo que representa uma Categoria Financeira editável (finance_categories).
 *
 * @property int $id
 * @property string $name Nome da categoria (ex: Moradia, Eletrônicos, Geral)
 * @property string $icon Classe Bootstrap Icons
 * @property string $color Cor hexadecimal de exibição
 * @property int $position Ordem de exibição nos selects
 * @property bool $is_active Indica se a categoria está ativa para novos lançamentos
 */
class Category extends Model
{
    protected $table = 'finance_categories';

    protected $fillable = [
        'name',
        'icon',
        'color',
        'position',
        'is_active',
    ];

    protected $casts = [
        'position' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Escopo para listar apenas categorias ativas na ordem configurada.
     */
    public function scopeActiveOrdered(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('position')->orderBy('name');
    }
}