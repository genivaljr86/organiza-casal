<?php

namespace Tests\Feature\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Services\ExpenseService;
use App\Modules\Finance\Services\IncomeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Carbon\Carbon;

/**
 * Testes de integração (Feature) do fluxo de Receitas e Saldo Livre.
 * Valida o cadastro de salários fixos e ganhos esporádicos via HTTP,
 * o reajuste salarial preservando histórico e o cálculo do Saldo Livre no Dashboard.
 */
class IncomeTest extends TestCase
{
    use RefreshDatabase;

    private Profile $genival;
    private Profile $julia;
    private ExpenseService $expenseService;
    private IncomeService $incomeService;

    /**
     * Prepara os perfis do casal e os serviços financeiros antes de cada teste.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 15, 10, 0));

        $this->genival = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        $this->julia = Profile::create(['name' => 'Júlia', 'badge_color' => '#0d6efd']);
        $this->expenseService = new ExpenseService();
        $this->incomeService = new IncomeService();
    }

    /**
     * Garante que o cadastro de receita fixa e extra via POST normaliza vírgula decimal
     * e atualiza os totais de Receita e Saldo Livre exibidos no Dashboard.
     */
    public function test_stores_incomes_and_calculates_free_balance_on_dashboard(): void
    {
        $currentMonth = now()->startOfMonth()->format('Y-m-d');

        // 1. Cadastra salário fixo de Genival via POST
        $resFixed = $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('finance.incomes.store'), [
                'title' => 'Salário UFSC',
                'profile_id' => $this->genival->id,
                'type' => 'fixed',
                'amount' => '4500,50',
                'receipt_day' => '02',
                'start_date' => $currentMonth,
            ]);

        $resFixed->assertRedirect();
        $resFixed->assertSessionHas('success');

        // 2. Cadastra renda extra esporádica (one_off) no mesmo mês
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('finance.incomes.store'), [
                'title' => 'Freela Sistema',
                'profile_id' => $this->genival->id,
                'type' => 'one_off',
                'amount' => '500,00',
                'receipt_day' => '15',
                'start_date' => $currentMonth,
            ]);

        // 3. Cadastra despesa compartilhada da Casa de R$ 2.000,00 (cota de R$ 1.000,00 para Genival)
        $this->expenseService->createExpense([
            'profile_id' => null,
            'title' => 'Aluguel',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 2000.00,
            'due_day' => 10,
            'start_date' => $currentMonth,
        ]);

        // Consulta o Dashboard no escopo 'mine_and_house' (Receita: 5000,50 | Despesa: 1000,00 | Livre: 4000,50)
        $dashboard = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index', ['scope' => 'mine_and_house']));

        $dashboard->assertStatus(200);
        $dashboard->assertViewHas('totalIncome', 5000.50);
        $dashboard->assertViewHas('totalAmount', 1000.00);
        $dashboard->assertViewHas('freeBalance', 4000.50);
    }

    /**
     * Valida o reajuste salarial via PUT a partir de um mês futuro,
     * confirmando que o salário anterior permanece inalterado nos meses passados.
     */
    public function test_adjusts_fixed_income_via_http_preserving_past_months(): void
    {
        $income = $this->incomeService->createIncome([
            'profile_id' => $this->genival->id,
            'title' => 'Salário UFSC',
            'type' => 'fixed',
            'amount' => 4000.00,
            'receipt_day' => 2,
            'start_date' => '2026-12-01',
        ]);

        // Reajusta o salário para R$ 4.800,00 a partir de 2027-02
        $response = $this->withSession(['active_profile_id' => $this->genival->id])
            ->put(route('finance.incomes.adjust', $income), [
                'amount' => '4800,00',
                'effective_month' => '2027-02',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Janeiro/2027 deve manter R$ 4.000,00
        $janDashboard = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index', ['month' => '2027-01', 'scope' => 'only_mine']));
        $janDashboard->assertViewHas('totalIncome', 4000.00);

        // Fevereiro/2027 deve exibir o novo valor de R$ 4.800,00
        $febDashboard = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index', ['month' => '2027-02', 'scope' => 'only_mine']));
        $febDashboard->assertViewHas('totalIncome', 4800.00);
    }

    /**
     * Valida o encerramento de uma receita fixa a partir de um mês específico via DELETE.
     */
    public function test_stops_fixed_income_from_selected_month(): void
    {
        $income = $this->incomeService->createIncome([
            'profile_id' => $this->genival->id,
            'title' => 'Bolsa Pesquisa',
            'type' => 'fixed',
            'amount' => 1500.00,
            'receipt_day' => 10,
            'start_date' => '2026-12-01',
        ]);

        // Encerra a bolsa a partir de 2027-03
        $response = $this->withSession(['active_profile_id' => $this->genival->id])
            ->delete(route('finance.incomes.destroy', $income), [
                'stop_month' => '2027-03',
            ]);

        $response->assertRedirect();

        // Fevereiro/2027 ainda possui a receita; Março/2027 não possui mais
        $febDashboard = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index', ['month' => '2027-02', 'scope' => 'only_mine']));
        $febDashboard->assertViewHas('totalIncome', 1500.00);

        $marDashboard = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index', ['month' => '2027-03', 'scope' => 'only_mine']));
        $marDashboard->assertViewHas('totalIncome', 0.00);
    }
}