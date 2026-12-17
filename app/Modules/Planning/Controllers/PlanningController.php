<?php

namespace App\Modules\Planning\Controllers;

use App\Core\Models\Profile;
use App\Http\Controllers\Controller;
use App\Modules\Planning\Models\Board;
use App\Modules\Planning\Models\Task;
use App\Modules\Planning\Models\TaskSubtask;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Services\ForecastService;
use App\Modules\Planning\Services\PlanningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Core\Services\NotificationCenterService;


/**
 * Controlador principal do módulo de Planejamento de Tarefas (Kanban).
 * Gerencia múltiplos quadros temáticos (estilo Notion/Gemini), cartões em 3 colunas
 * (Não Iniciado, Em Andamento, Concluído) e checklist de subtarefas expansíveis.
 */
class PlanningController extends Controller
{
    public function __construct(
        protected PlanningService $planningService,
        protected ForecastService $forecastService
    ) {}

    /**
     * Exibe a interface principal de Planejamento com lista lateral de quadros
     * e o quadro Kanban ativo selecionado (ou o primeiro ativo por padrão).
     */
    public function index(Request $request, ?Board $board = null): View|RedirectResponse
    {
        $activeProfile = Profile::find(session('active_profile_id'));
        if (!$activeProfile) {
            return redirect()->route('profiles.index');
        }

        $showArchived = (bool) $request->boolean('archived');
        $boards = $this->planningService->getBoards($showArchived);
        $archivedCount = Board::where('is_archived', true)->count();

        // Seleciona o quadro informado na URL ou o primeiro da lista disponível
        $activeBoard = $board ?? $boards->first();

        // Filtro de escopo do casal: 'all', 'mine_and_house' ou 'only_mine'
        $scope = $request->query('scope', 'all');

        $groupedTasks = $activeBoard
            ? $this->planningService->getGroupedTasksForBoard($activeBoard, $scope, $activeProfile->id)
            : [
                'not_started' => collect(),
                'in_progress' => collect(),
                'completed' => collect(),
            ];

        $profiles = Profile::orderBy('id')->get();
        $categories = Category::activeOrdered()->get();

        $projections = [
            'all' => $this->forecastService->getMonthlyProjection(12, null),
            'mine_and_house' => $this->forecastService->getMonthlyProjection(12, $activeProfile->id),
        ];

        return view('modules.planning.index', compact(
            'activeProfile',
            'profiles',
            'categories',
            'projections',
            'boards',
            'activeBoard',
            'showArchived',
            'archivedCount',
            'scope',
            'groupedTasks'
        ));
    }

    /**
     * Cria um novo quadro Kanban temático e redireciona diretamente para ele.
     */
    public function storeBoard(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('createBoard', [
            'title' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:20',
        ], [
            'title.required' => 'Informe o nome do quadro (ex: Cozinha, Viagem).',
        ]);

        $board = $this->planningService->createBoard($data);

        return redirect()
            ->route('planning.index', $board)
            ->with('success', "Quadro \"{$board->title}\" criado com sucesso!");
    }

    /**
     * Atualiza título, descrição, ícone ou cor de um quadro existente.
     */
    public function updateBoard(Request $request, Board $board): RedirectResponse
    {
        $data = $request->validateWithBag('editBoard', [
            'title' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'icon' => 'nullable|string|max:50',
            'color' => 'nullable|string|max:20',
        ], [
            'title.required' => 'Informe o nome do quadro.',
        ]);

        $board->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? $board->icon,
            'color' => $data['color'] ?? $board->color,
        ]);

        return back()->with('success', 'Quadro atualizado!');
    }

    /**
     * Alterna o estado de arquivamento de um quadro Kanban.
     */
    public function toggleArchiveBoard(Board $board): RedirectResponse
    {
        $newState = !$board->is_archived;
        $board->update(['is_archived' => $newState]);

        $msg = $newState ? 'Quadro arquivado com sucesso.' : 'Quadro restaurado para os ativos.';

        return redirect()
            ->route('planning.index')
            ->with('success', $msg);
    }

    /**
     * Remove permanentemente um quadro Kanban e todas as suas tarefas/subtarefas.
     */
    public function destroyBoard(Board $board): RedirectResponse
    {
        $board->delete();

        return redirect()
            ->route('planning.index')
            ->with('success', 'Quadro excluído permanentemente.');
    }

    /**
     * Cria uma nova tarefa dentro do quadro ativo.
     */
    public function storeTask(Request $request, Board $board): RedirectResponse
    {
        $data = $request->validateWithBag('createTask', [
            'title' => 'required|string|max:150',
            'profile_id' => 'nullable|exists:profiles,id',
            'status' => 'required|in:not_started,in_progress,completed',
            'due_date' => 'nullable|date',
            'description' => 'nullable|string|max:2000',
        ], [
            'title.required' => 'Informe o título da tarefa.',
        ]);

        $this->planningService->createTask($board, $data);

        return back()->with('success', 'Tarefa adicionada ao quadro!');
    }

    /**
     * Atualiza os dados principais de uma tarefa a partir do modal de detalhes.
     */
    public function updateTask(Request $request, Task $task): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:150',
            'profile_id' => 'nullable|exists:profiles,id',
            'status' => 'required|in:not_started,in_progress,completed',
            'due_date' => 'nullable|date',
            'description' => 'nullable|string|max:2000',
        ], [
            'title.required' => 'O título da tarefa é obrigatório.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator, 'editTask')
                ->withInput()
                ->with('open_task_id', $task->id);
        }

        $this->planningService->updateTask($task, $validator->validated());

        return back()
            ->with('success', 'Tarefa atualizada!')
            ->with('open_task_id', $task->id);
    }

    /**
     * Endpoint para movimentação de cartões entre colunas e reordenação
     * (suporta tanto requisições JSON via Drag & Drop quanto formulários rápidos).
     */
    public function moveTask(Request $request, Task $task): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'status' => 'required|in:not_started,in_progress,completed',
            'ordered_ids' => 'nullable|array',
            'ordered_ids.*' => 'integer',
        ]);

        $this->planningService->moveTask(
            $task,
            $data['status'],
            $data['ordered_ids'] ?? null
        );

        if ($request->expectsJson()) {
            return response()->json(['status' => 'ok']);
        }

        return back()->with('success', 'Status da tarefa atualizado!');
    }

    /**
     * Exclui uma tarefa e suas subtarefas vinculadas.
     */
    public function destroyTask(Task $task): RedirectResponse
    {
        $task->delete();

        return back()->with('success', 'Tarefa excluída.');
    }

    /**
     * Adiciona uma nova subtarefa ao checklist de uma tarefa.
     * Responde em JSON para atualização reativa via Alpine.js ou redireciona
     * mantendo o modal aberto em submissões tradicionais.
     */
    public function storeSubtask(Request $request, Task $task, NotificationCenterService $notificationService): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
        ], [
            'title.required' => 'Informe o título da subtarefa.',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors(),
                ], 422);
            }

            return back()
                ->withErrors($validator, 'createSubtask')
                ->withInput()
                ->with('open_task_id', $task->id);
        }

        $subtask = $this->planningService->addSubtask($task, $validator->validated());

        if ($request->expectsJson()) {
            return response()->json([
                'subtask' => $this->serializeSubtask($subtask),
                'counts' => $this->taskCounts($task),
            ], 201);
        }

        $actorId = (int) session('active_profile_id');

        if ($actorId > 0 && is_null($task->profile_id)) {
            $actorName = \App\Core\Models\Profile::find($actorId)?->name ?? 'Seu parceiro';

            $notificationService->notifyPartner(
                actorProfileId: $actorId,
                channelSource: 'planning',
                type: 'partner_task_created',
                title: "{$actorName} criou uma tarefa da Casa",
                body: $task->title,
                actionUrl: route('planning.index', ['board' => $task->board_id], false),
                payload: ['task_id' => $task->id, 'board_id' => $task->board_id]
            );
        }

        return back()
            ->with('success', 'Item adicionado ao checklist!')
            ->with('open_task_id', $task->id);
    }

    /**
     * Atualiza título ou descrição detalhada de uma subtarefa existente
     * (suporta chamada assíncrona via Alpine/fetch ou PUT tradicional).
     */
    public function updateSubtask(Request $request, TaskSubtask $subtask): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
        ]);

        $this->planningService->updateSubtask($subtask, $data);

        if ($request->expectsJson()) {
            return response()->json([
                'subtask' => $this->serializeSubtask($subtask->fresh()),
                'counts' => $this->taskCounts($subtask->task),
            ]);
        }

        return back()
            ->with('success', 'Subtarefa atualizada!')
            ->with('open_task_id', $subtask->task_id);
    }

    /**
     * Alterna o status de conclusão (marcado/desmarcado) de uma subtarefa
     * (suporta chamada assíncrona via Alpine/fetch ou POST tradicional).
     */
    public function toggleSubtask(Request $request, TaskSubtask $subtask): JsonResponse|RedirectResponse
    {
        $updated = $this->planningService->toggleSubtask($subtask);

        if ($request->expectsJson()) {
            return response()->json([
                'subtask' => $this->serializeSubtask($updated),
                'counts' => $this->taskCounts($subtask->task),
            ]);
        }

        return back()->with('open_task_id', $subtask->task_id);
    }

    /**
     * Remove um item do checklist de subtarefas
     * (suporta chamada assíncrona via Alpine/fetch ou DELETE tradicional).
     */
    public function destroySubtask(Request $request, TaskSubtask $subtask): JsonResponse|RedirectResponse
    {
        $task = $subtask->task;
        $taskId = $subtask->task_id;
        $subtaskId = $subtask->id;

        $this->planningService->deleteSubtask($subtask);

        if ($request->expectsJson()) {
            return response()->json([
                'deleted_id' => $subtaskId,
                'counts' => $this->taskCounts($task),
            ]);
        }

        return back()
            ->with('success', 'Subtarefa removida.')
            ->with('open_task_id', $taskId);
    }

    /**
     * Padroniza a representação JSON da subtarefa consumida pelo Alpine.js,
     * incluindo as URLs RESTful de atualização, toggle e exclusão.
     *
     * @return array<string, mixed>
     */
    private function serializeSubtask(TaskSubtask $subtask): array
    {
        return [
            'id' => $subtask->id,
            'title' => $subtask->title,
            'description' => $subtask->description,
            'is_completed' => (bool) $subtask->is_completed,
            'update_url' => route('planning.subtasks.update', $subtask),
            'toggle_url' => route('planning.subtasks.toggle', $subtask),
            'destroy_url' => route('planning.subtasks.destroy', $subtask),
        ];
    }

    /**
     * Retorna os contadores atualizados do checklist para sincronizar
     * o cabeçalho do modal e o badge do cartão no quadro Kanban.
     *
     * @return array{total: int, completed: int}
     */
    private function taskCounts(Task $task): array
    {
        return [
            'total' => $task->subtasks()->count(),
            'completed' => $task->subtasks()->where('is_completed', true)->count(),
        ];
    }

    /**
     * Persiste a ordem vertical das tarefas na coluna de destino (suporta reordenar
     * na mesma coluna ou mover entre colunas já na posição exata onde foi solto).
     */
    public function reorderTasks(Request $request, NotificationCenterService $notificationService): JsonResponse
    {
        $data = $request->validate([
            'board_id' => 'required|integer|exists:planning_boards,id',
            'task_id' => 'required|integer|exists:planning_tasks,id',
            'status' => ['required', 'string', Rule::in(['not_started', 'in_progress', 'completed'])],
            'task_ids' => 'required|array|min:1',
            'task_ids.*' => 'integer|exists:planning_tasks,id',
        ]);

        $task = Task::where('id', $data['task_id'])
            ->where('board_id', $data['board_id'])
            ->first();

        $wasNotCompleted = $task && $task->status !== 'completed';

        DB::transaction(function () use ($data) {
            // Garante que o status da tarefa movida foi atualizado caso tenha trocado de coluna
            Task::where('id', $data['task_id'])
                ->where('board_id', $data['board_id'])
                ->update(['status' => $data['status']]);

            // Persiste a ordem exata da coluna de destino
            foreach ($data['task_ids'] as $index => $id) {
                Task::where('id', $id)
                    ->where('board_id', $data['board_id'])
                    ->update([
                        'status' => $data['status'],
                        'position' => $index + 1,
                    ]);
            }
        });

        if ($wasNotCompleted && $data['status'] === 'completed') {
            $actorId = (int) session('active_profile_id');

            if ($actorId > 0 && (is_null($task->profile_id) || (int) $task->profile_id !== $actorId)) {
                $actorName = \App\Core\Models\Profile::find($actorId)?->name ?? 'Seu parceiro';

                $notificationService->notifyPartner(
                    actorProfileId: $actorId,
                    channelSource: 'planning',
                    type: 'partner_task_completed',
                    title: "{$actorName} concluiu uma tarefa",
                    body: $task->title,
                    actionUrl: route('planning.index', ['board' => $task->board_id], false),
                    payload: ['task_id' => $task->id, 'board_id' => $task->board_id]
                );
            }
        }

        return response()->json(['ok' => true]);
    }
}