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
}