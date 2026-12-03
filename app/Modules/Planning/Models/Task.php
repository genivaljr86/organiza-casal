<?php

namespace App\Modules\Planning\Models;

use App\Core\Models\Profile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo que representa um cartão de tarefa no quadro Kanban (planning_tasks).
 * Segue o mesmo padrão de propriedade do módulo financeiro: profile_id nulo indica
 * responsabilidade conjunta ("Casa"), enquanto um ID vincula ao membro específico.
 *
 * @property int $id
 * @property int $board_id ID do quadro Kanban pai
 * @property int|null $profile_id ID do perfil responsável (null = Casa)
 * @property string $title Título da tarefa
 * @property string|null $description Detalhamento livre da tarefa
 * @property string $status Coluna atual: 'not_started', 'in_progress' ou 'completed'
 * @property \Illuminate\Support\Carbon|null $due_date Data estimada de conclusão
 * @property int $position Ordem do cartão dentro da coluna
 * @property-read string $owner_name
 * @property-read string $owner_color
 * @property-read bool $is_overdue
 * @property-read string $status_label
 */
class Task extends Model
{
    protected $table = 'planning_tasks';

    protected $fillable = [
        'board_id',
        'profile_id',
        'title',
        'description',
        'status',
        'due_date',
        'position',
    ];

    protected $casts = [
        'due_date' => 'date',
        'position' => 'integer',
    ];

    /**
     * Relacionamento: quadro Kanban ao qual esta tarefa pertence.
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class, 'board_id');
    }

    /**
     * Relacionamento: perfil responsável pela tarefa (null = Casa).
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    /**
     * Relacionamento: checklist de subtarefas vinculadas, ordenadas por posição.
     */
    public function subtasks(): HasMany
    {
        return $this->hasMany(TaskSubtask::class, 'task_id')->orderBy('position')->orderBy('id');
    }

    /**
     * Accessor ($task->owner_name): nome do responsável ou 'Casa' quando compartilhada.
     */
    public function getOwnerNameAttribute(): string
    {
        return $this->profile ? $this->profile->name : 'Casa';
    }

    /**
     * Accessor ($task->owner_color): cor da etiqueta do perfil ou verde esmeralda (#10b981) para Casa.
     */
    public function getOwnerColorAttribute(): string
    {
        return $this->profile ? $this->profile->badge_color : '#10b981';
    }

    /**
     * Accessor ($task->is_overdue): indica se a data estimada já passou e a tarefa não foi concluída.
     */
    public function getIsOverdueAttribute(): bool
    {
        return $this->status !== 'completed'
            && $this->due_date !== null
            && $this->due_date->lt(today());
    }

    /**
     * Accessor ($task->status_label): rótulo legível em português da coluna atual.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'in_progress' => 'Em Andamento',
            'completed' => 'Concluído',
            default => 'Não Iniciado',
        };
    }
}