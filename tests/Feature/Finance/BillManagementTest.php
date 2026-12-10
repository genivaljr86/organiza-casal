<?php

namespace Tests\Feature\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Services\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes de integração (Feature) do painel financeiro (BillController).
 * Valida proteção de sessão, filtros de escopo ('all', 'mine_and_house', 'only_mine'),
 * normalização de inputs brasileiros, baixa de faturas, edição de valores e exclusão.
 */
class BillManagementTest extends TestCase
{
    use RefreshDatabase;

    private Profile $genival;
    private Profile $julia;
    private ExpenseService $expenseService;

    /**
     * Prepara os dois perfis do casal e o serviço de despesas antes de cada teste.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->genival = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        $this->julia = Profile::create(['name' => 'Júlia', 'badge_color' => '#0d6efd']);
        $this->expenseService = new ExpenseService();
    }

    /**
     * Garante que acessar o dashboard sem perfil ativo na sessão redireciona para a escolha de perfis.
     */
    public function test_redirects_to_profile_selection_when_no_active_profile_in_session(): void
    {
        $response = $this->get(route('finance.bills.index'));

        $response->assertRedirect(route('profiles.index'));
    }

    /**
     * Valida os filtros de escopo ('all', 'mine_and_house' e 'only_mine') e o cálculo
     * dos totalizadores dos cards com divisão 50/50 para contas da Casa em 'mine_and_house'.
     */
    public function test_filters_bills_by_scope_and_calculates_proportional_card_totals(): void
    {
        $currentMonth = now()->startOfMonth()->format('Y-m-d');

        // Conta da Casa: R$ 1.000,00 (vale R$ 500,00 para Genival em 'mine_and_house')
        $this->expenseService->createExpense([
            'profile_id' => null,
            'title' => 'Aluguel Casa',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 1000.00,
            'due_day' => 10,
            'start_date' => $currentMonth,
        ]);

        // Conta individual de Genival: R$ 200,00
        $this->expenseService->createExpense([
            'profile_id' => $this->genival->id,
            'title' => 'Internet Genival',
            'category' => 'Serviços',
            'type' => 'fixed',
            'base_amount' => 200.00,
            'due_day' => 12,
            'start_date' => $currentMonth,
        ]);

        // Conta individual de Júlia: R$ 300,00
        $this->expenseService->createExpense([
            'profile_id' => $this->julia->id,
            'title' => 'Academia Júlia',
            'category' => 'Saúde',
            'type' => 'fixed',
            'base_amount' => 300.00,
            'due_day' => 15,
            'start_date' => $currentMonth,
        ]);

        // 1. Escopo 'all' (Todas da Casa): R$ 1.500,00 no total
        $resAll = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index', ['scope' => 'all']));
        $resAll->assertStatus(200);
        $resAll->assertViewHas('totalAmount', 1500.00);

        // 2. Escopo 'mine_and_house' (Minhas + Casa): R$ 500,00 (50% Casa) + R$ 200,00 = R$ 700,00
        $resMineAndHouse = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index', ['scope' => 'mine_and_house']));
        $resMineAndHouse->assertStatus(200);
        $resMineAndHouse->assertViewHas('totalAmount', 700.00);
        $resMineAndHouse->assertSee('Aluguel Casa');
        $resMineAndHouse->assertSee('Internet Genival');
        $resMineAndHouse->assertDontSee('Academia Júlia');

        // 3. Escopo 'only_mine' (Só Minhas): apenas R$ 200,00 de Genival
        $resOnlyMine = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index', ['scope' => 'only_mine']));
        $resOnlyMine->assertStatus(200);
        $resOnlyMine->assertViewHas('totalAmount', 200.00);
        $resOnlyMine->assertViewHas('bills', function ($bills) {
            return !$bills->contains(fn ($bill) => $bill->expense->title === 'Aluguel Casa');
        });
    }

    /**
     * Testa o cadastro de despesa via POST normalizando vírgula decimal ('150,75')
     * e dia de vencimento com zero à esquerda ('07').
     */
    public function test_stores_expense_normalizing_brazilian_decimal_and_leading_zero_day(): void
    {
        $response = $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('finance.expenses.store'), [
                'title' => 'Seguro Moto',
                'profile_id' => $this->genival->id,
                'category' => 'Transporte',
                'type' => 'installment',
                'base_amount' => '150,75',
                'total_installments' => 3,
                'due_day' => '07',
                'start_date' => '2026-05-01',
                'notes' => 'Parcelado no cartão',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('finance_expenses', [
            'title' => 'Seguro Moto',
            'base_amount' => 150.75,
            'due_day' => 7,
            'total_installments' => 3,
            'notes' => 'Parcelado no cartão',
        ]);

        $this->assertDatabaseCount('finance_bills', 3);
    }

    /**
     * Valida a baixa de pagamento de uma fatura e a atualização de valor de uma conta variável.
     */
    public function test_toggles_bill_payment_and_updates_variable_bill_amount(): void
    {
        $expense = $this->expenseService->createExpense([
            'profile_id' => null,
            'title' => 'Luz Celesc',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 180.00,
            'due_day' => 15,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        $bill = $expense->bills()->first();
        $this->assertEquals('needs_review', $bill->status);

        // Atualiza valor real da fatura variável com vírgula (rota PUT)
        $updateResponse = $this->withSession(['active_profile_id' => $this->genival->id])
            ->put(route('finance.bills.update-details', $bill), [
                'amount' => '210,40',
                'update_base' => '1',
            ]);

        $updateResponse->assertRedirect();
        $bill->refresh();
        $this->assertEquals(210.40, (float) $bill->amount);
        $this->assertEquals('pending', $bill->status);

        // Marca a fatura como paga (rota POST)
        $payResponse = $this->withSession(['active_profile_id' => $this->genival->id])
            ->post(route('finance.bills.toggle-pay', $bill));

        $payResponse->assertRedirect();
        $bill->refresh();
        $this->assertEquals('paid', $bill->status);
        $this->assertEquals($this->genival->id, $bill->paid_by_profile_id);
    }

    /**
     * Valida a hierarquia de cores do título do mês na tela de Controle de Contas:
     * 1. Vermelho ('text-danger') se houver qualquer conta atrasada (mesmo havendo conta vencendo em breve);
     * 2. Amarelo ('text-warning') se não houver atrasadas, mas houver conta vencendo em breve;
     * 3. Branco ('text-white') como estado padrão quando não há pendências urgentes.
     */
    public function test_applies_month_title_color_hierarchy_based_on_bill_urgency(): void
    {
        $currentMonth = now()->startOfMonth()->format('Y-m-d');

        // 1. Estado padrão (sem atrasos nem vencimentos próximos): deve ser branco ('text-white')
        $resDefault = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index'));
        $resDefault->assertViewHas('monthTitleColorClass', 'text-white');

        // 2. Adiciona conta vencendo em 2 dias: deve mudar para amarelo ('text-warning')
        $dueSoonExpense = Expense::create([
            'profile_id' => $this->genival->id,
            'title' => 'Fatura Cartão',
            'category' => 'Cartão de Crédito',
            'type' => 'fixed',
            'base_amount' => 300.00,
            'due_day' => today()->addDays(2)->day,
            'start_date' => $currentMonth,
        ]);

        Bill::create([
            'expense_id' => $dueSoonExpense->id,
            'due_date' => today()->addDays(2),
            'amount' => 300.00,
            'status' => 'pending',
        ]);

        $resDueSoon = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index'));
        $resDueSoon->assertViewHas('monthTitleColorClass', 'text-warning');

        // 3. Adiciona conta vencida ontem (coexistindo com a de vencimento próximo):
        // Vermelho ('text-danger') deve prevalecer na hierarquia
        $overdueExpense = Expense::create([
            'profile_id' => $this->genival->id,
            'title' => 'Condomínio Atrasado',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 450.00,
            'due_day' => today()->subDay()->day,
            'start_date' => $currentMonth,
        ]);

        Bill::create([
            'expense_id' => $overdueExpense->id,
            'due_date' => today()->subDay(),
            'amount' => 450.00,
            'status' => 'pending',
        ]);

        $resOverdue = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index'));
        $resOverdue->assertViewHas('monthTitleColorClass', 'text-danger');
    }

    /**
     * Garante que os botões de abertura dos modais de nova despesa e nova receita
     * estão presentes nos cabeçalhos de suas respectivas tabelas.
     */
    public function test_renders_contextual_creation_buttons_on_table_headers(): void
    {
        $response = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index'));

        $response->assertStatus(200);
        $response->assertSee('data-bs-target="#newExpenseModal"', false);
        $response->assertSee('data-bs-target="#newIncomeModal"', false);
        $response->assertSee('Nova Conta / Parcelamento');
        $response->assertSee('Nova Receita / Extra');
    }

    /**
     * Valida que os indicadores de atenção no topo exibem as contagens e tooltips
     * corretos para contas atrasadas, vencendo em breve e variáveis pendentes.
     */
    public function test_displays_accurate_attention_badge_counts_and_tooltips(): void
    {
        $currentMonth = now()->startOfMonth()->format('Y-m-d');

        // 1. Cria 1 conta atrasada (vencida ontem)
        $overdueExpense = Expense::create([
            'profile_id' => $this->genival->id,
            'title' => 'Condomínio Atrasado',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 450.00,
            'due_day' => today()->subDay()->day,
            'start_date' => $currentMonth,
        ]);

        Bill::create([
            'expense_id' => $overdueExpense->id,
            'due_date' => today()->subDay(),
            'amount' => 450.00,
            'status' => 'pending',
        ]);

        // 2. Cria 2 contas vencendo em breve (dentro dos próximos 3 dias)
        foreach (['Internet Fibra', 'Seguro Auto'] as $index => $title) {
            $dueSoonExpense = Expense::create([
                'profile_id' => $this->genival->id,
                'title' => $title,
                'category' => 'Serviços',
                'type' => 'fixed',
                'base_amount' => 120.00,
                'due_day' => today()->addDays($index + 1)->day,
                'start_date' => $currentMonth,
            ]);

            Bill::create([
                'expense_id' => $dueSoonExpense->id,
                'due_date' => today()->addDays($index + 1),
                'amount' => 120.00,
                'status' => 'pending',
            ]);
        }

        // 3. Cria 1 conta variável aguardando confirmação de valor ('needs_review')
        $this->expenseService->createExpense([
            'profile_id' => null,
            'title' => 'Energia Celesc',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 190.00,
            'due_day' => 25,
            'start_date' => $currentMonth,
        ]);

        $response = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('finance.bills.index'));

        $response->assertStatus(200);

        // Valida as coleções enviadas para os badges indicadores
        $response->assertViewHas('overdueBills', fn ($bills) => $bills->count() === 1);
        $response->assertViewHas('dueSoonBills', fn ($bills) => $bills->count() === 2);
        $response->assertViewHas('reviewBills', fn ($bills) => $bills->count() === 1);

        // Valida os textos e tooltips renderizados no HTML
        $response->assertSee('Atrasada(s): Condomínio Atrasado');
        $response->assertSee('Vence em até 3 dias: Internet Fibra, Seguro Auto');
        $response->assertSee('Confirmar valor variável: Energia Celesc');
    }

    public function test_renders_session_feedback_as_floating_toast(): void
    {
        $response = $this->withSession([
            'active_profile_id' => $this->genival->id,
            'success' => 'Operação realizada com sucesso!',
        ])->get(route('finance.bills.index'));

        $response->assertStatus(200);
        $response->assertSee('toast-container position-fixed bottom-0 end-0', false);
        $response->assertSee('Operação realizada com sucesso!');
    }

    /**
     * Verifica se excluir uma despesa remove o contrato e suas faturas em cascata.
     */
    public function test_destroys_expense_and_its_bills(): void
    {
        $expense = $this->expenseService->createExpense([
            'profile_id' => $this->genival->id,
            'title' => 'Assinatura',
            'category' => 'Lazer',
            'type' => 'fixed',
            'base_amount' => 45.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        $response = $this->withSession(['active_profile_id' => $this->genival->id])
            ->delete(route('finance.expenses.destroy', $expense));

        $response->assertRedirect();
        $this->assertDatabaseMissing('finance_expenses', ['id' => $expense->id]);
        $this->assertDatabaseCount('finance_bills', 0);
    }
}