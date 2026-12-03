<?php

namespace App\Modules\Planning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo que representa um Quadro Kanban temático (planning_boards),
 * como "Cozinha", "Lavanderia", "Viagem" ou "Reforma".
 *
 * @property int $id
 * @property string $title Título do quadro
 * @property string|null $description Subtítulo ou objetivo do quadro
 * @property string $icon Ícone Bootstrap Icons (ex: bi-kanban, bi-house-heart)
 * @property string $color Cor hexadecimal de identificação na barra lateral
 * @property int $position Ordem de exibição na lista lateral
 * @property bool $is_archived Indica se o quadro foi arquivado
 * @property-read int $completed_tasks_count
 * @property-read int $total_tasks_count
 * @property-read int $progress_percentage
 */
class Board extends Model
{
    protected $table = 'planning_boards';

    protected $fillable = [
        'title',
        'description',
        'icon',
        'color',
        'position',
        'is_archived',
    ];

    protected $casts = [
        'position' => 'integer',
        'is_archived' => 'boolean',
    ];

    /**
     * Relacionamento: todas as tarefas vinculadas a este quadro, ordenadas por posição.
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'board_id')->orderBy('position')->orderBy('id');
    }

    /**
     * Accessor ($board->total_tasks_count): retorna a quantidade total de tarefas do quadro.
     */
    public function getTotalTasksCountAttribute(): int
    {
        return $this->relationLoaded('tasks')
            ? $this->tasks->count()
            : $this->tasks()->count();
    }

    /**
     * Accessor ($board->completed_tasks_count): retorna a quantidade de tarefas concluídas.
     */
    public function getCompletedTasksCountAttribute(): int
    {
        return $this->relationLoaded('tasks')
            ? $this->tasks->where('status', 'completed')->count()
            : $this->tasks()->where('status', 'completed')->count();
    }

    /**
     * Accessor ($board->progress_percentage): percentual de conclusão (0 a 100) do quadro.
     */
    public function getProgressPercentageAttribute(): int
    {
        $total = $this->total_tasks_count;
        if ($total === 0) {
            return 0;
        }

        return (int) round(($this->completed_tasks_count / $total) * 100);
    }
}