<?php

namespace App\Modules\Planning\Controllers;

use App\Core\Models\Profile;
use App\Http\Controllers\Controller;
use App\Modules\Planning\Models\Board;
use App\Modules\Planning\Models\Task;
use App\Modules\Planning\Models\TaskSubtask;
use App\Modules\Planning\Services\PlanningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Controlador principal do módulo de Planejamento de Tarefas (Kanban).
 * Gerencia múltiplos quadros temáticos (estilo Notion/Gemini), cartões em 3 colunas
 * (Não Iniciado, Em Andamento, Concluído) e checklist de subtarefas expansíveis.
 */
class PlanningController extends Controller
{
    public function __construct(
        protected PlanningService $planningService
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

        return view('modules.planning.index', compact(
            'activeProfile',
            'profiles',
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
     * Adiciona uma nova subtarefa ao checklist de uma tarefa e mantém o modal aberto.
     */
    public function storeSubtask(Request $request, Task $task): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
        ], [
            'title.required' => 'Informe o título da subtarefa.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator, 'createSubtask')
                ->withInput()
                ->with('open_task_id', $task->id);
        }

        $this->planningService->addSubtask($task, $validator->validated());

        return back()
            ->with('success', 'Item adicionado ao checklist!')
            ->with('open_task_id', $task->id);
    }

    /**
     * Atualiza título ou descrição detalhada de uma subtarefa existente.
     */
    public function updateSubtask(Request $request, TaskSubtask $subtask): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
        ]);

        $this->planningService->updateSubtask($subtask, $data);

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
                'status' => 'ok',
                'is_completed' => $updated->is_completed,
            ]);
        }

        return back()->with('open_task_id', $subtask->task_id);
    }

    /**
     * Remove um item do checklist de subtarefas e mantém o modal da tarefa aberto.
     */
    public function destroySubtask(TaskSubtask $subtask): RedirectResponse
    {
        $taskId = $subtask->task_id;
        $this->planningService->deleteSubtask($subtask);

        return back()
            ->with('success', 'Subtarefa removida.')
            ->with('open_task_id', $taskId);
    }
}