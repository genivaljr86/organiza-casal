<?php

namespace Tests\Unit\Planning;

use App\Core\Models\Profile;
use App\Modules\Planning\Services\PlanningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes unitários do serviço PlanningService.
 * Valida a criação de múltiplos quadros Kanban, agrupamento por status,
 * filtragem por responsável do casal, movimentação de cartões e ciclo completo de subtarefas.
 */
class PlanningServiceTest extends TestCase
{
    use RefreshDatabase;

    private PlanningService $service;

    /**
     * Instancia o serviço de planejamento antes de cada teste.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PlanningService();
    }

    /**
     * Garante que múltiplos quadros são criados em ordem e calculam o progresso corretamente.
     */
    public function test_creates_multiple_boards_and_tracks_completion_progress(): void
    {
        $cozinha = $this->service->createBoard(['title' => 'Cozinha', 'icon' => 'bi-cup-hot']);
        $lavanderia = $this->service->createBoard(['title' => 'Lavanderia', 'icon' => 'bi-droplet']);

        $this->service->createTask($cozinha, ['title' => 'Envelopamento', 'status' => 'completed']);
        $this->service->createTask($cozinha, ['title' => 'Mesa Retrátil', 'status' => 'not_started']);

        $boards = $this->service->getBoards();

        $this->assertCount(2, $boards);
        $this->assertEquals('Cozinha', $boards[0]->title);
        $this->assertEquals('Lavanderia', $boards[1]->title);
        $this->assertEquals(2, $boards[0]->total_tasks_count);
        $this->assertEquals(1, $boards[0]->completed_tasks_count);
        $this->assertEquals(50, $boards[0]->progress_percentage);
    }

    /**
     * Valida o agrupamento nas 3 colunas do Kanban e a filtragem por escopo do casal
     * ('all', 'mine_and_house' e 'only_mine').
     */
    public function test_groups_tasks_by_column_and_filters_by_couple_scope(): void
    {
        $genival = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        $julia = Profile::create(['name' => 'Júlia', 'badge_color' => '#0d6efd']);

        $board = $this->service->createBoard(['title' => 'Reforma Apartamento']);

        // Tarefa compartilhada da Casa em 'not_started'
        $this->service->createTask($board, [
            'profile_id' => null,
            'title' => 'Piso Laminado',
            'status' => 'not_started',
        ]);

        // Tarefa individual de Genival em 'in_progress'
        $this->service->createTask($board, [
            'profile_id' => $genival->id,
            'title' => 'Instalar Aterramento',
            'status' => 'in_progress',
        ]);

        // Tarefa individual da Júlia em 'completed'
        $this->service->createTask($board, [
            'profile_id' => $julia->id,
            'title' => 'Escolher Cortinas',
            'status' => 'completed',
        ]);

        // Escopo 'all': enxerga as 3 tarefas
        $all = $this->service->getGroupedTasksForBoard($board, 'all');
        $this->assertCount(1, $all['not_started']);
        $this->assertCount(1, $all['in_progress']);
        $this->assertCount(1, $all['completed']);

        // Escopo 'mine_and_house' para Genival: enxerga Casa + Genival, oculta tarefa individual da Júlia
        $mineAndHouse = $this->service->getGroupedTasksForBoard($board, 'mine_and_house', $genival->id);
        $this->assertCount(1, $mineAndHouse['not_started']);
        $this->assertCount(1, $mineAndHouse['in_progress']);
        $this->assertCount(0, $mineAndHouse['completed']);

        // Escopo 'only_mine' para Genival: enxerga apenas a tarefa individual dele
        $onlyMine = $this->service->getGroupedTasksForBoard($board, 'only_mine', $genival->id);
        $this->assertCount(0, $onlyMine['not_started']);
        $this->assertCount(1, $onlyMine['in_progress']);
        $this->assertCount(0, $onlyMine['completed']);
    }

    /**
     * Valida a movimentação e reordenação de tarefas entre colunas (Drag & Drop),
     * atualização de dados da tarefa e o CRUD completo de subtarefas (criar, editar, alternar e excluir).
     */
    public function test_moves_tasks_between_columns_and_manages_subtasks_lifecycle(): void
    {
        $board = $this->service->createBoard(['title' => 'Viagem']);

        $taskA = $this->service->createTask($board, ['title' => 'Reservar Hotel', 'status' => 'not_started']);
        $taskB = $this->service->createTask($board, ['title' => 'Comprar Passagens', 'status' => 'in_progress']);

        // Move taskA para 'in_progress' posicionando-a antes de taskB
        $this->service->moveTask($taskA, 'in_progress', [$taskA->id, $taskB->id]);

        $grouped = $this->service->getGroupedTasksForBoard($board, 'all');
        $this->assertCount(0, $grouped['not_started']);
        $this->assertEquals([$taskA->id, $taskB->id], $grouped['in_progress']->pluck('id')->all());

        // Atualiza data estimada e descrição da tarefa
        $updatedTask = $this->service->updateTask($taskA, [
            'title' => 'Reservar Hotel em São Paulo',
            'description' => 'Próximo ao metrô Paulista.',
            'due_date' => '2027-01-15',
            'status' => 'in_progress',
        ]);
        $this->assertEquals('Reservar Hotel em São Paulo', $updatedTask->title);
        $this->assertEquals('2027-01-15', $updatedTask->due_date->format('Y-m-d'));

        // Adiciona subtarefa com descrição expansível
        $subtask = $this->service->addSubtask($taskA, [
            'title' => 'Comparar diárias com café da manhã',
            'description' => 'Verificar cancelamento grátis até 7 dias antes.',
        ]);

        $this->assertFalse($subtask->is_completed);
        $this->assertEquals('Verificar cancelamento grátis até 7 dias antes.', $subtask->description);

        // Edita título e descrição da subtarefa
        $editedSubtask = $this->service->updateSubtask($subtask, [
            'title' => 'Comparar diárias reembolsáveis',
            'description' => 'Incluir opção de café da manhã.',
        ]);
        $this->assertEquals('Comparar diárias reembolsáveis', $editedSubtask->title);

        // Alterna conclusão da subtarefa
        $toggled = $this->service->toggleSubtask($editedSubtask);
        $this->assertTrue($toggled->is_completed);

        // Remove a subtarefa e confirma exclusão no banco
        $this->service->deleteSubtask($toggled);
        $this->assertDatabaseMissing('planning_subtasks', ['id' => $subtask->id]);
    }
}