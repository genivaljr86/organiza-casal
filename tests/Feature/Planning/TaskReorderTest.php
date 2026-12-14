<?php

namespace Tests\Feature\Planning;

use App\Core\Models\Profile;
use App\Modules\Planning\Models\Board;
use App\Modules\Planning\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes funcionais para a reordenação vertical e movimentação entre colunas
 * via drag-and-drop no quadro Kanban (PATCH /planejamento/tarefas/reordenar).
 */
class TaskReorderTest extends TestCase
{
    use RefreshDatabase;

    protected Profile $profile;
    protected Board $board;

    protected function setUp(): void
    {
        parent::setUp();

        $this->profile = Profile::create([
            'name' => 'Genival Jr',
            'badge_color' => '#0d6efd',
        ]);

        $this->board = Board::create([
            'title' => 'Reforma Apartamento',
        ]);
    }

    /**
     * Garante que arrastar cartões dentro da mesma coluna persiste as novas
     * posições no banco e reflete na ordem de exibição do quadro.
     */
    public function test_reorders_tasks_within_same_column_and_persists_positions(): void
    {
        $taskA = Task::create([
            'board_id' => $this->board->id,
            'profile_id' => $this->profile->id,
            'title' => 'Cotar piso vinílico',
            'status' => 'not_started',
            'position' => 1,
        ]);

        $taskB = Task::create([
            'board_id' => $this->board->id,
            'profile_id' => $this->profile->id,
            'title' => 'Medir sala de estar',
            'status' => 'not_started',
            'position' => 2,
        ]);

        $taskC = Task::create([
            'board_id' => $this->board->id,
            'profile_id' => $this->profile->id,
            'title' => 'Comprar rodapé',
            'status' => 'not_started',
            'position' => 3,
        ]);

        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->patchJson(route('planning.tasks.reorder'), [
                'board_id' => $this->board->id,
                'task_id' => $taskC->id,
                'status' => 'not_started',
                'task_ids' => [$taskC->id, $taskA->id, $taskB->id],
            ]);

        $response->assertOk()->assertJson(['ok' => true]);

        $this->assertEquals(1, $taskC->fresh()->position);
        $this->assertEquals(2, $taskA->fresh()->position);
        $this->assertEquals(3, $taskB->fresh()->position);

        // Confirma que a página do quadro carrega os cartões na ordem persistida
        $this->withSession(['active_profile_id' => $this->profile->id])
            ->get(route('planning.index', ['board' => $this->board->id]))
            ->assertOk()
            ->assertSeeInOrder([
                'Comprar rodapé',
                'Cotar piso vinílico',
                'Medir sala de estar',
            ]);
    }

    /**
     * Garante que arrastar uma tarefa de uma coluna para uma posição específica
     * de outra coluna atualiza simultaneamente o status e as posições da coluna destino.
     */
    public function test_moves_task_to_specific_position_in_another_column(): void
    {
        $sourceTask = Task::create([
            'board_id' => $this->board->id,
            'profile_id' => $this->profile->id,
            'title' => 'Escolher torneira',
            'status' => 'not_started',
            'position' => 1,
        ]);

        $inProgress1 = Task::create([
            'board_id' => $this->board->id,
            'profile_id' => $this->profile->id,
            'title' => 'Instalar bancada',
            'status' => 'in_progress',
            'position' => 1,
        ]);

        $inProgress2 = Task::create([
            'board_id' => $this->board->id,
            'profile_id' => $this->profile->id,
            'title' => 'Pintar paredes',
            'status' => 'in_progress',
            'position' => 2,
        ]);

        // Solta $sourceTask no meio da coluna 'in_progress' (posição 2)
        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->patchJson(route('planning.tasks.reorder'), [
                'board_id' => $this->board->id,
                'task_id' => $sourceTask->id,
                'status' => 'in_progress',
                'task_ids' => [$inProgress1->id, $sourceTask->id, $inProgress2->id],
            ]);

        $response->assertOk()->assertJson(['ok' => true]);

        $sourceTask->refresh();
        $this->assertEquals('in_progress', $sourceTask->status);
        $this->assertEquals(2, $sourceTask->position);
        $this->assertEquals(1, $inProgress1->fresh()->position);
        $this->assertEquals(3, $inProgress2->fresh()->position);
    }

    /**
     * Garante que payloads inválidos são rejeitados e tarefas de outro quadro
     * não têm sua posição ou status alterados.
     */
    public function test_validates_payload_and_isolates_tasks_from_other_boards(): void
    {
        $otherBoard = Board::create(['title' => 'Viagem Férias']);

        $otherTask = Task::create([
            'board_id' => $otherBoard->id,
            'profile_id' => $this->profile->id,
            'title' => 'Comprar passagens',
            'status' => 'not_started',
            'position' => 1,
        ]);

        $ownTask = Task::create([
            'board_id' => $this->board->id,
            'profile_id' => $this->profile->id,
            'title' => 'Revisar elétrica',
            'status' => 'not_started',
            'position' => 1,
        ]);

        // Status inválido deve retornar 422
        $this->withSession(['active_profile_id' => $this->profile->id])
            ->patchJson(route('planning.tasks.reorder'), [
                'board_id' => $this->board->id,
                'task_id' => $ownTask->id,
                'status' => 'coluna_inexistente',
                'task_ids' => [$ownTask->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // Envio tentando incluir ID de tarefa de outro quadro não altera a tarefa alheia
        $this->withSession(['active_profile_id' => $this->profile->id])
            ->patchJson(route('planning.tasks.reorder'), [
                'board_id' => $this->board->id,
                'task_id' => $otherTask->id,
                'status' => 'completed',
                'task_ids' => [$otherTask->id, $ownTask->id],
            ])
            ->assertOk();

        $otherTask->refresh();
        $this->assertEquals($otherBoard->id, $otherTask->board_id);
        $this->assertEquals('not_started', $otherTask->status);
        $this->assertEquals(1, $otherTask->position);
    }
}