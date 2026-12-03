<?php

namespace Tests\Feature\Planning;

use App\Core\Models\Profile;
use App\Modules\Planning\Models\Board;
use App\Modules\Planning\Models\Task;
use App\Modules\Planning\Models\TaskSubtask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes de integração (Feature) do módulo de Planejamento de Tarefas.
 * Valida a criação e troca entre múltiplos quadros Kanban, CRUD de tarefas,
 * movimentação entre colunas, filtro por responsável e ciclo de vida das subtarefas.
 */
class PlanningBoardTest extends TestCase
{
    use RefreshDatabase;

    private Profile $genival;
    private Profile $julia;

    /**
     * Prepara os perfis do casal antes de cada teste de integração.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->genival = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        $this->julia = Profile::create(['name' => 'Júlia', 'badge_color' => '#0d6efd']);
    }

    /**
     * Garante que usuários sem perfil ativo são redirecionados para a tela de perfis.
     */
    public function test_redirects_to_profiles_when_no_active_profile_in_session(): void
    {
        $response = $this->get(route('planning.index'));
        $response->assertRedirect(route('profiles.index'));
    }

    /**
     * Valida a criação de múltiplos quadros temáticos, troca entre eles na sidebar
     * e arquivamento de quadros concluídos.
     */
    public function test_creates_switches_and_archives_multiple_kanban_boards(): void
    {
        // Cria o quadro "Cozinha"
        $resBoard1 = $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('planning.boards.store'), [
                'title' => 'Cozinha',
                'description' => 'Melhorias da cozinha',
                'icon' => 'bi-cup-hot',
                'color' => '#0d6efd',
            ]);

        $cozinha = Board::where('title', 'Cozinha')->firstOrFail();
        $resBoard1->assertRedirect(route('planning.index', $cozinha));

        // Cria o quadro "Lavanderia"
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('planning.boards.store'), [
                'title' => 'Lavanderia',
                'icon' => 'bi-droplet',
            ]);

        $lavanderia = Board::where('title', 'Lavanderia')->firstOrFail();

        // Acessa a página selecionando o quadro "Cozinha" e confirma que ambos aparecem na lista
        $viewRes = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('planning.index', ['board' => $cozinha->id]));

        $viewRes->assertStatus(200);
        $viewRes->assertSee('Cozinha');
        $viewRes->assertSee('Lavanderia');
        $viewRes->assertViewHas('activeBoard', fn (Board $b) => $b->id === $cozinha->id);

        // Arquiva o quadro "Lavanderia"
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('planning.boards.archive', $lavanderia))
            ->assertRedirect(route('planning.index'));

        $this->assertTrue($lavanderia->fresh()->is_archived);
    }

    /**
     * Valida a criação de tarefas nas colunas Kanban, atualização de dados,
     * movimentação entre colunas e filtragem por escopo do casal.
     */
    public function test_creates_moves_and_filters_tasks_within_a_board(): void
    {
        $board = Board::create(['title' => 'Cozinha', 'icon' => 'bi-cup-hot']);

        // Cria tarefa compartilhada da Casa em 'not_started'
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('planning.tasks.store', $board), [
                'title' => 'Mesa Retrátil',
                'profile_id' => '',
                'status' => 'not_started',
                'due_date' => '2027-02-10',
                'description' => 'Medir parede antes de encomendar.',
            ])
            ->assertRedirect();

        // Cria tarefa individual da Júlia em 'in_progress'
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('planning.tasks.store', $board), [
                'title' => 'Porta guardanapo',
                'profile_id' => $this->julia->id,
                'status' => 'in_progress',
            ])
            ->assertRedirect();

        $mesa = Task::where('title', 'Mesa Retrátil')->firstOrFail();
        $portaGuardanapo = Task::where('title', 'Porta guardanapo')->firstOrFail();

        // Filtro 'mine_and_house' para Genival deve exibir Mesa Retrátil e ocultar Porta guardanapo
        $filteredRes = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('planning.index', ['board' => $board->id, 'scope' => 'mine_and_house']));

        $filteredRes->assertStatus(200);
        $filteredRes->assertSee('Mesa Retrátil');
        $filteredRes->assertDontSee('Porta guardanapo');

        // Move "Mesa Retrátil" para 'completed' via endpoint JSON (Drag & Drop)
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->postJson(route('planning.tasks.move', $mesa), [
                'status' => 'completed',
            ])
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        $this->assertEquals('completed', $mesa->fresh()->status);

        // Exclui tarefa individual
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->delete(route('planning.tasks.destroy', $portaGuardanapo))
            ->assertRedirect();

        $this->assertDatabaseMissing('planning_tasks', ['id' => $portaGuardanapo->id]);
    }

    /**
     * Valida o ciclo completo das subtarefas (adicionar com descrição detalhada,
     * editar, marcar como concluída e remover) mantendo o modal da tarefa aberto.
     */
    public function test_manages_task_subtasks_checklist_via_http(): void
    {
        $board = Board::create(['title' => 'Viagem']);
        $task = Task::create([
            'board_id' => $board->id,
            'title' => 'Organizar Roteiro',
            'status' => 'in_progress',
        ]);

        // 1. Adiciona subtarefa com descrição expansível
        $addRes = $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('planning.subtasks.store', $task), [
                'title' => 'Comprar ingressos do museu',
                'description' => 'Reservar horário das 10h no site oficial.',
            ]);

        $addRes->assertRedirect();
        $addRes->assertSessionHas('open_task_id', $task->id);

        $subtask = TaskSubtask::where('task_id', $task->id)->firstOrFail();
        $this->assertEquals('Reservar horário das 10h no site oficial.', $subtask->description);
        $this->assertFalse($subtask->is_completed);

        // 2. Edita subtarefa
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->put(route('planning.subtasks.update', $subtask), [
                'title' => 'Comprar ingressos antecipados',
                'description' => 'Aplicar cupom de desconto.',
            ])
            ->assertRedirect();

        $this->assertEquals('Comprar ingressos antecipados', $subtask->fresh()->title);

        // 3. Alterna conclusão da subtarefa
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('planning.subtasks.toggle', $subtask))
            ->assertRedirect();

        $this->assertTrue($subtask->fresh()->is_completed);

        // 4. Remove subtarefa
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->delete(route('planning.subtasks.destroy', $subtask))
            ->assertRedirect();

        $this->assertDatabaseMissing('planning_subtasks', ['id' => $subtask->id]);
    }

    // =========================================================================
    // Subtasks Reactive Checklist (JSON / AJAX endpoints)
    // =========================================================================

    public function test_creates_subtask_via_json_without_page_reload(): void
    {
        $board = Board::create([
            'title' => 'Kitchen Renovation',
            'icon' => 'bi-cup-hot',
            'color' => '#0d6efd',
            'position' => 0,
        ]);

        $task = Task::create([
            'board_id' => $board->id,
            'title' => 'Cabinet Wrapping',
            'status' => 'not_started',
            'position' => 0,
        ]);

        $response = $this->postJson(route('planning.subtasks.store', $task), [
            'title' => 'Quote matte vinyl',
            'description' => 'Measure upper cabinet doors',
        ]);

        $response->assertCreated()
            ->assertJsonPath('subtask.title', 'Quote matte vinyl')
            ->assertJsonPath('subtask.description', 'Measure upper cabinet doors')
            ->assertJsonPath('subtask.is_completed', false)
            ->assertJsonPath('counts.total', 1)
            ->assertJsonPath('counts.completed', 0);

        $this->assertDatabaseHas('planning_subtasks', [
            'task_id' => $task->id,
            'title' => 'Quote matte vinyl',
            'position' => 1,
        ]);
    }

    public function test_toggles_subtask_completion_via_json(): void
    {
        $board = Board::create([
            'title' => 'Kitchen Renovation',
            'icon' => 'bi-cup-hot',
            'color' => '#0d6efd',
            'position' => 0,
        ]);

        $task = Task::create([
            'board_id' => $board->id,
            'title' => 'Cabinet Wrapping',
            'status' => 'not_started',
            'position' => 0,
        ]);

        $subtask = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Buy handles',
            'is_completed' => false,
            'position' => 0,
        ]);

        $response = $this->postJson(route('planning.subtasks.toggle', $subtask));

        $response->assertOk()
            ->assertJsonPath('subtask.is_completed', true)
            ->assertJsonPath('counts.total', 1)
            ->assertJsonPath('counts.completed', 1);

        $this->assertTrue($subtask->fresh()->is_completed);
    }

    public function test_updates_subtask_title_and_description_via_json(): void
    {
        $board = Board::create([
            'title' => 'Kitchen Renovation',
            'icon' => 'bi-cup-hot',
            'color' => '#0d6efd',
            'position' => 0,
        ]);

        $task = Task::create([
            'board_id' => $board->id,
            'title' => 'Cabinet Wrapping',
            'status' => 'not_started',
            'position' => 0,
        ]);

        $subtask = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Old title',
            'description' => null,
            'is_completed' => false,
            'position' => 0,
        ]);

        $response = $this->putJson(route('planning.subtasks.update', $subtask), [
            'title' => 'Updated title',
            'description' => 'Store link saved here',
        ]);

        $response->assertOk()
            ->assertJsonPath('subtask.title', 'Updated title')
            ->assertJsonPath('subtask.description', 'Store link saved here');

        $this->assertDatabaseHas('planning_subtasks', [
            'id' => $subtask->id,
            'title' => 'Updated title',
            'description' => 'Store link saved here',
        ]);
    }

    public function test_deletes_subtask_via_json_and_updates_counts(): void
    {
        $board = Board::create([
            'title' => 'Kitchen Renovation',
            'icon' => 'bi-cup-hot',
            'color' => '#0d6efd',
            'position' => 0,
        ]);

        $task = Task::create([
            'board_id' => $board->id,
            'title' => 'Cabinet Wrapping',
            'status' => 'not_started',
            'position' => 0,
        ]);

        $subtask = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Temporary item',
            'is_completed' => true,
            'position' => 0,
        ]);

        $response = $this->deleteJson(route('planning.subtasks.destroy', $subtask));

        $response->assertOk()
            ->assertJsonPath('deleted_id', $subtask->id)
            ->assertJsonPath('counts.total', 0)
            ->assertJsonPath('counts.completed', 0);

        $this->assertDatabaseMissing('planning_subtasks', ['id' => $subtask->id]);
    }
}