<?php

namespace Tests\Feature\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Services\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes de integração (Feature) do Simulador de Impacto Futuro (SimulatorController).
 * Valida o carregamento das projeções duplas ('all' e 'mine_and_house'),
 * criação de cenários simulados, efetivação como compra real e exclusão.
 */
class SimulatorTest extends TestCase
{
    use RefreshDatabase;

    private Profile $genival;
    private ExpenseService $expenseService;

    /**
     * Configura o perfil ativo e o serviço de despesas antes de cada teste.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->genival = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        $this->expenseService = new ExpenseService();
    }

    /**
     * Garante que a tela do simulador entrega as duas projeções de 12 meses ('all' e 'mine_and_house').
     */
    public function test_renders_simulator_with_both_scope_projections(): void
    {
        $response = $this->withSession(['active_profile_id' => $this->genival->id])
                ->get(route('finance.simulator.index'));

        $response->assertStatus(200);
        $response->assertViewHas('projections', function (array $projections) {
            return isset($projections['all'], $projections['mine_and_house'])
                && $projections['all']->count() === 12
                && $projections['mine_and_house']->count() === 12;
        });
    }

    /**
     * Valida o salvamento de um cenário simulado (is_simulation = true) sem poluir as contas reais.
     */
    public function test_stores_simulation_scenario(): void
    {
        $response = $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('finance.simulator.store'), [
                'title' => 'Ar Condicionado',
                'profile_id' => '',
                'category' => 'Casa',
                'base_amount' => '250,00',
                'total_installments' => 10,
                'due_day' => '15',
                'start_date' => now()->addMonth()->startOfMonth()->format('Y-m-d'),
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('finance_expenses', [
            'title' => 'Ar Condicionado',
            'base_amount' => 250.00,
            'total_installments' => 10,
            'is_simulation' => true,
        ]);
    }

    /**
     * Testa a efetivação (promoção) de um cenário simulado para despesa real
     * e o descarte de outro cenário simulado.
     */
    public function test_promotes_and_destroys_simulation_scenarios(): void
    {
        $simToPromote = $this->expenseService->createExpense([
            'profile_id' => null,
            'title' => 'Lava-Louças',
            'category' => 'Casa',
            'type' => 'installment',
            'base_amount' => 300.00,
            'total_installments' => 8,
            'due_day' => 10,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
            'is_simulation' => true,
        ]);

        $simToDelete = $this->expenseService->createExpense([
            'profile_id' => $this->genival->id,
            'title' => 'Console Portátil',
            'category' => 'Lazer',
            'type' => 'installment',
            'base_amount' => 200.00,
            'total_installments' => 5,
            'due_day' => 10,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
            'is_simulation' => true,
        ]);

        // Efetiva a primeira simulação
        $promoteResponse = $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('finance.simulator.promote', $simToPromote));

        $promoteResponse->assertRedirect(route('finance.bills.index'));
        $simToPromote->refresh();
        $this->assertFalse($simToPromote->is_simulation);

        // Descarta a segunda simulação
        $deleteResponse = $this->withSession(['active_profile_id' => $this->genival->id])
            ->delete(route('finance.simulator.destroy', $simToDelete));

        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('finance_expenses', ['id' => $simToDelete->id]);
    }
}