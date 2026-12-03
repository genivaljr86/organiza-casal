<?php

namespace App\Modules\Planning\Services;

use App\Modules\Planning\Models\Board;
use App\Modules\Planning\Models\Task;
use App\Modules\Planning\Models\TaskSubtask;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Serviço responsável pelas regras de negócio do Planejamento de Tarefas (Kanban):
 * criação e gerenciamento de quadros temáticos, organização de cartões por coluna,
 * movimentação entre status, filtros por responsável do casal e checklist de subtarefas.
 */
class PlanningService
{
    /**
     * Retorna todos os quadros ativos ordenados por posição na lista lateral,
     * já carregando as contagens de tarefas totais e concluídas.
     *
     * @param bool $includeArchived Quando true, retorna apenas quadros arquivados
     * @return Collection<int, Board>
     */
    public function getBoards(bool $includeArchived = false): Collection
    {
        return Board::withCount([
            'tasks as total_tasks_count',
            'tasks as completed_tasks_count' => fn ($q) => $q->where('status', 'completed'),
        ])
            ->where('is_archived', $includeArchived)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * Cria um novo quadro Kanban posicionando-o ao final da lista lateral.
     *
     * @param array<string, mixed> $data Dados validados do quadro
     * @return Board
     */
    public function createBoard(array $data): Board
    {
        $nextPosition = (int) Board::max('position') + 1;

        return Board::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? 'bi-kanban',
            'color' => $data['color'] ?? '#0d6efd',
            'position' => $nextPosition,
            'is_archived' => false,
        ]);
    }

    /**
     * Retorna as tarefas de um quadro agrupadas pelas 3 colunas do Kanban
     * ('not_started', 'in_progress', 'completed'), aplicando o filtro de escopo do casal.
     *
     * @param Board $board Quadro ativo
     * @param string $scope Filtro de responsável: 'all', 'mine_and_house' ou 'only_mine'
     * @param int|null $activeProfileId ID do perfil logado na sessão
     * @return array<string, Collection<int, Task>> Mapa indexado pelos 3 status do quadro
     */
    public function getGroupedTasksForBoard(Board $board, string $scope = 'all', ?int $activeProfileId = null): array
    {
        $tasks = Task::with(['profile', 'subtasks'])
            ->where('board_id', $board->id)
            ->when($scope === 'mine_and_house' && $activeProfileId, function ($q) use ($activeProfileId) {
                $q->where(function ($sub) use ($activeProfileId) {
                    $sub->where('profile_id', $activeProfileId)
                        ->orWhereNull('profile_id');
                });
            })
            ->when($scope === 'only_mine' && $activeProfileId, function ($q) use ($activeProfileId) {
                $q->where('profile_id', $activeProfileId);
            })
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return [
            'not_started' => $tasks->where('status', 'not_started')->values(),
            'in_progress' => $tasks->where('status', 'in_progress')->values(),
            'completed' => $tasks->where('status', 'completed')->values(),
        ];
    }

    /**
     * Cria uma nova tarefa dentro de um quadro Kanban (e opcionalmente suas subtarefas iniciais).
     *
     * @param Board $board Quadro destino
     * @param array<string, mixed> $data Dados validados da tarefa
     * @return Task
     */
    public function createTask(Board $board, array $data): Task
    {
        return DB::transaction(function () use ($board, $data) {
            $status = $data['status'] ?? 'not_started';
            $nextPosition = (int) Task::where('board_id', $board->id)
                ->where('status', $status)
                ->max('position') + 1;

            $task = Task::create([
                'board_id' => $board->id,
                'profile_id' => !empty($data['profile_id']) ? $data['profile_id'] : null,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'status' => $status,
                'due_date' => !empty($data['due_date']) ? $data['due_date'] : null,
                'position' => $nextPosition,
            ]);

            // Caso subtarefas iniciais tenham sido enviadas junto no formulário
            if (!empty($data['subtasks']) && is_array($data['subtasks'])) {
                foreach ($data['subtasks'] as $index => $subData) {
                    if (empty(trim((string) ($subData['title'] ?? '')))) {
                        continue;
                    }

                    TaskSubtask::create([
                        'task_id' => $task->id,
                        'title' => trim((string) $subData['title']),
                        'description' => !empty($subData['description']) ? trim((string) $subData['description']) : null,
                        'is_completed' => false,
                        'position' => $index + 1,
                    ]);
                }
            }

            return $task->load(['profile', 'subtasks']);
        });
    }

    /**
     * Atualiza os dados principais de uma tarefa existente.
     *
     * @param Task $task Tarefa a ser atualizada
     * @param array<string, mixed> $data Dados validados
     * @return Task
     */
    public function updateTask(Task $task, array $data): Task
    {
        $newStatus = $data['status'] ?? $task->status;

        // Se mudou de coluna via modal, posiciona no final da nova coluna
        if ($newStatus !== $task->status) {
            $data['position'] = (int) Task::where('board_id', $task->board_id)
                ->where('status', $newStatus)
                ->max('position') + 1;
        }

        $task->update([
            'profile_id' => array_key_exists('profile_id', $data) ? ($data['profile_id'] ?: null) : $task->profile_id,
            'title' => $data['title'] ?? $task->title,
            'description' => array_key_exists('description', $data) ? $data['description'] : $task->description,
            'status' => $newStatus,
            'due_date' => array_key_exists('due_date', $data) ? (!empty($data['due_date']) ? $data['due_date'] : null) : $task->due_date,
            'position' => $data['position'] ?? $task->position,
        ]);

        return $task->fresh(['profile', 'subtasks']);
    }

    /**
     * Move uma tarefa para outra coluna e/ou reordena os cartões na coluna de destino
     * (usado tanto pelo Drag & Drop quanto pelos botões rápidos de movimentação).
     *
     * @param Task $task Tarefa movimentada
     * @param string $targetStatus Coluna de destino ('not_started', 'in_progress', 'completed')
     * @param array<int, int>|null $orderedTaskIds Lista ordenada dos IDs na coluna de destino
     * @return Task
     */
    public function moveTask(Task $task, string $targetStatus, ?array $orderedTaskIds = null): Task
    {
        return DB::transaction(function () use ($task, $targetStatus, $orderedTaskIds) {
            if (!empty($orderedTaskIds)) {
                $task->update(['status' => $targetStatus]);

                foreach ($orderedTaskIds as $index => $id) {
                    Task::where('board_id', $task->board_id)
                        ->where('id', (int) $id)
                        ->update([
                            'status' => $targetStatus,
                            'position' => $index + 1,
                        ]);
                }
            } else {
                $nextPosition = (int) Task::where('board_id', $task->board_id)
                    ->where('status', $targetStatus)
                    ->where('id', '!=', $task->id)
                    ->max('position') + 1;

                $task->update([
                    'status' => $targetStatus,
                    'position' => $nextPosition,
                ]);
            }

            return $task->fresh(['profile', 'subtasks']);
        });
    }

    /**
     * Adiciona um novo item ao checklist de subtarefas de uma tarefa.
     *
     * @param Task $task Tarefa pai
     * @param array<string, mixed> $data Dados validados (title e description opcional)
     * @return TaskSubtask
     */
    public function addSubtask(Task $task, array $data): TaskSubtask
    {
        $nextPosition = (int) $task->subtasks()->max('position') + 1;

        return TaskSubtask::create([
            'task_id' => $task->id,
            'title' => $data['title'],
            'description' => !empty($data['description']) ? $data['description'] : null,
            'is_completed' => false,
            'position' => $nextPosition,
        ]);
    }

    /**
     * Atualiza o título ou a descrição detalhada de uma subtarefa existente.
     *
     * @param TaskSubtask $subtask Subtarefa a editar
     * @param array<string, mixed> $data Dados validados
     * @return TaskSubtask
     */
    public function updateSubtask(TaskSubtask $subtask, array $data): TaskSubtask
    {
        $subtask->update([
            'title' => $data['title'] ?? $subtask->title,
            'description' => array_key_exists('description', $data) ? $data['description'] : $subtask->description,
        ]);

        return $subtask->fresh();
    }

    /**
     * Alterna o estado de conclusão (marcado/desmarcado) de uma subtarefa.
     *
     * @param TaskSubtask $subtask Subtarefa clicada
     * @return TaskSubtask
     */
    public function toggleSubtask(TaskSubtask $subtask): TaskSubtask
    {
        $subtask->update([
            'is_completed' => !$subtask->is_completed,
        ]);

        return $subtask->fresh();
    }

    /**
     * Remove permanentemente um item do checklist de subtarefas.
     *
     * @param TaskSubtask $subtask Subtarefa a ser excluída
     */
    public function deleteSubtask(TaskSubtask $subtask): void
    {
        $subtask->delete();
    }
}