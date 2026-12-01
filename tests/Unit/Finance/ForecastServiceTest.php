<?php

namespace Tests\Unit\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Services\ExpenseService;
use App\Modules\Finance\Services\ForecastService;
use App\Modules\Finance\Services\IncomeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes unitários do serviço ForecastService (Simulador de Impacto Futuro).
 * Valida a projeção mensal de receitas, comprometimento real, cenários simulados
 * e saldo livre projetado (incluindo a divisão 50/50 da Casa).
 */
class ForecastServiceTest extends TestCase
{
    use RefreshDatabase;

    private ExpenseService $expenseService;
    private IncomeService $incomeService;
    private ForecastService $forecastService;

    /**
     * Inicializa os serviços necessários antes de cada teste.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->expenseService = new ExpenseService();
        $this->incomeService = new IncomeService();
        $this->forecastService = new ForecastService($this->expenseService, $this->incomeService);
    }

    /**
     * Garante que a projeção mensal contabiliza 100% no escopo geral, aplica 50%
     * nas despesas/simulações da Casa no escopo individual e calcula o saldo livre corretamente.
     */
    public function test_projects_real_and_simulated_expenses_with_free_balance(): void
    {
        $genival = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        $julia = Profile::create(['name' => 'Júlia', 'badge_color' => '#0d6efd']);

        // Salário de Genival: R$ 3.000,00/mês
        $this->incomeService->createIncome([
            'profile_id' => $genival->id,
            'title' => 'Salário Genival',
            'type' => 'fixed',
            'amount' => 3000.00,
            'receipt_day' => 5,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        // Despesa fixa da Casa: R$ 1.000,00 (cota de R$ 500,00 para Genival)
        $this->expenseService->createExpense([
            'profile_id' => null,
            'title' => 'Condomínio',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 1000.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        // Despesa individual da Júlia: R$ 300,00 (não deve aparecer no escopo de Genival)
        $this->expenseService->createExpense([
            'profile_id' => $julia->id,
            'title' => 'Curso Júlia',
            'category' => 'Educação',
            'type' => 'fixed',
            'base_amount' => 300.00,
            'due_day' => 12,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        // Simulação compartilhada da Casa em 2x de R$ 400,00 (cota de R$ 200,00 para Genival)
        $this->expenseService->createExpense([
            'profile_id' => null,
            'title' => 'Sofá Novo',
            'category' => 'Casa',
            'type' => 'installment',
            'base_amount' => 400.00,
            'total_installments' => 2,
            'due_day' => 15,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
            'is_simulation' => true,
        ]);

        $allProjection = $this->forecastService->getMonthlyProjection(3, null);
        $genivalProjection = $this->forecastService->getMonthlyProjection(3, $genival->id);

        // Valida totais do mês atual no escopo geral ('all')
        $this->assertEquals(1300.00, $allProjection[0]['real_total']);
        $this->assertEquals(400.00, $allProjection[0]['simulated_total']);
        $this->assertEquals(3000.00, $allProjection[0]['income_total']);
        $this->assertEquals(1300.00, $allProjection[0]['free_balance']);

        // Valida totais do mês atual no escopo de Genival ('mine_and_house')
        $this->assertEquals(500.00, $genivalProjection[0]['real_total']);
        $this->assertEquals(200.00, $genivalProjection[0]['simulated_total']);
        $this->assertEquals(700.00, $genivalProjection[0]['combined_total']);
        $this->assertEquals(3000.00, $genivalProjection[0]['income_total']);
        $this->assertEquals(2300.00, $genivalProjection[0]['free_balance']);

        // Valida o 3º mês (índice 2): as 2 parcelas da simulação já foram quitadas
        $this->assertEquals(0.00, $genivalProjection[2]['simulated_total']);
        $this->assertEquals(2500.00, $genivalProjection[2]['free_balance']);
    }

    /**
     * Verifica se a promoção de uma simulação altera is_simulation para false,
     * tornando-a uma compra real no sistema.
     */
    public function test_promotes_simulation_to_real_expense(): void
    {
        $simulation = $this->expenseService->createExpense([
            'profile_id' => null,
            'title' => 'TV OLED',
            'category' => 'Eletrônicos',
            'type' => 'installment',
            'base_amount' => 500.00,
            'total_installments' => 6,
            'due_day' => 10,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
            'is_simulation' => true,
        ]);

        $this->assertTrue($simulation->is_simulation);

        $this->forecastService->promoteSimulationToReal($simulation);
        $simulation->refresh();

        $this->assertFalse($simulation->is_simulation);
    }
}