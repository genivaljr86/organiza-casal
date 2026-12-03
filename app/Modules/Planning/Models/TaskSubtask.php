<?php

namespace App\Modules\Planning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo que representa um item de checklist (subtarefa) dentro de uma tarefa Kanban.
 * Possui título curto para leitura rápida e descrição opcional exibida sob demanda.
 *
 * @property int $id
 * @property int $task_id ID da tarefa pai
 * @property string $title Título do item do checklist
 * @property string|null $description Detalhes extras exibidos ao expandir o item
 * @property bool $is_completed Indica se o item foi marcado como concluído
 * @property int $position Ordem de exibição no checklist
 */
class TaskSubtask extends Model
{
    protected $table = 'planning_subtasks';

    protected $fillable = [
        'task_id',
        'title',
        'description',
        'is_completed',
        'position',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
        'position' => 'integer',
    ];

    /**
     * Relacionamento: tarefa pai à qual esta subtarefa pertence.
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }
}