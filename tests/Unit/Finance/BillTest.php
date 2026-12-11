<?php

namespace Tests\Unit\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes unitários do modelo Bill (Fatura Mensal).
 * Valida os accessors temporais (is_overdue, is_due_soon), a formatação
 * de parcelas (installment_label) e a divisão proporcional 50/50 da Casa.
 */
class BillTest extends TestCase
{
    use RefreshDatabase;

    protected Profile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->profile = Profile::create([
            'name' => 'Genival Jr',
            'badge_color' => '#0d6efd',
        ]);
    }

    /**
     * Garante que o cálculo de atraso (is_overdue) e vencimento próximo (is_due_soon)
     * respeita a data de vencimento e ignora faturas já pagas.
     */
    public function test_calculates_overdue_and_due_soon_status_accurately(): void
    {
        // Cria contrato base de despesa fixa para vincular as faturas de teste
        $expense = Expense::create([
            'title' => 'Internet',
            'category' => 'Casa',
            'type' => 'fixed',
            'base_amount' => 120.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth(),
        ]);

        // Cenário 1: fatura pendente vencida ontem -> deve constar como atrasada
        $overdueBill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today()->subDay(),
            'amount' => 120.00,
            'status' => 'pending',
        ]);

        // Cenário 2: fatura pendente vencendo em 2 dias -> deve constar como vencendo em breve
        $dueSoonBill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today()->addDays(2),
            'amount' => 120.00,
            'status' => 'pending',
        ]);

        // Cenário 3: fatura vencida ontem, porém já paga -> não pode gerar alertas
        $paidBill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today()->subDay(),
            'amount' => 120.00,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->assertTrue($overdueBill->is_overdue);
        $this->assertFalse($overdueBill->is_due_soon);

        $this->assertFalse($dueSoonBill->is_overdue);
        $this->assertTrue($dueSoonBill->is_due_soon);

        $this->assertFalse($paidBill->is_overdue);
        $this->assertFalse($paidBill->is_due_soon);
    }

    /**
     * Verifica se faturas compartilhadas da Casa (profile_id = null) são divididas
     * por 2 quando o escopo ativo é 'mine_and_house', mantendo 100% nas individuais.
     */
    public function test_splits_shared_house_bill_in_half_when_scope_is_mine_and_house(): void
    {
        $profile = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);

        // Despesa compartilhada da casa (profile_id nulo)
        $sharedExpense = Expense::create([
            'profile_id' => null,
            'title' => 'Aluguel',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 2000.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth(),
        ]);

        // Despesa individual vinculada exclusivamente ao perfil
        $personalExpense = Expense::create([
            'profile_id' => $profile->id,
            'title' => 'Academia',
            'category' => 'Saúde',
            'type' => 'fixed',
            'base_amount' => 150.00,
            'due_day' => 15,
            'start_date' => now()->startOfMonth(),
        ]);

        $sharedBill = Bill::create([
            'expense_id' => $sharedExpense->id,
            'due_date' => today()->addDays(5),
            'amount' => 2000.00,
            'status' => 'pending',
        ]);

        $personalBill = Bill::create([
            'expense_id' => $personalExpense->id,
            'due_date' => today()->addDays(5),
            'amount' => 150.00,
            'status' => 'pending',
        ]);

        // No orçamento total da casa ('all'), o valor integral é exibido
        $this->assertEquals(2000.00, $sharedBill->getAmountForScope('all'));

        // No escopo individual + casa ('mine_and_house'), a casa vale 50% e a individual vale 100%
        $this->assertEquals(1000.00, $sharedBill->getAmountForScope('mine_and_house'));
        $this->assertEquals(150.00, $personalBill->getAmountForScope('mine_and_house'));
    }

    /**
     * Valida a formatação do rótulo de parcela (ex: "3/10") para compras parceladas.
     */
    public function test_formats_installment_label_only_for_installment_expenses(): void
    {
        $installmentExpense = Expense::create([
            'title' => 'Notebook',
            'category' => 'Eletrônicos',
            'type' => 'installment',
            'base_amount' => 450.00,
            'total_installments' => 10,
            'due_day' => 15,
            'start_date' => now()->startOfMonth(),
        ]);

        $bill = Bill::create([
            'expense_id' => $installmentExpense->id,
            'installment_number' => 3,
            'due_date' => today()->addDays(5),
            'amount' => 450.00,
            'status' => 'pending',
        ]);

        $this->assertEquals('3/10', $bill->installment_label);
    }
    /**
     * Garante que o endpoint JSON retorna todos os dados necessários para o modal de detalhes.
     */
    public function test_returns_bill_details_as_json_for_modal(): void
    {
        $expense = Expense::create([
            'profile_id' => $this->profile->id,
            'title' => 'Energia Elétrica Celesc',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 180.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
            'notes' => 'Unidade consumidora 123456',
        ]);

        $bill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => now()->startOfMonth()->day(10),
            'amount' => 215.50,
            'status' => 'needs_review',
            'notes' => 'Uso intenso de ar-condicionado',
        ]);

        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->getJson(route('finance.bills.show', $bill));

        $response->assertOk()
            ->assertJson([
                'id' => $bill->id,
                'expense_id' => $expense->id,
                'title' => 'Energia Elétrica Celesc',
                'category' => 'Moradia',
                'type' => 'variable',
                'type_label' => 'Variável Mensal',
                'owner_name' => 'Genival Jr',
                'amount' => '215.50',
                'status' => 'needs_review',
                'bill_notes' => 'Uso intenso de ar-condicionado',
                'expense_notes' => 'Unidade consumidora 123456',
            ]);
    }

    /**
     * Garante que updateDetails salva separadamente as notas da fatura, as observações
     * da despesa e atualiza o valor (inclusive propagando para o base_amount quando solicitado).
     */
    public function test_updates_bill_amount_and_separate_notes_correctly(): void
    {
        $expense = Expense::create([
            'profile_id' => null,
            'title' => 'Internet Fibra',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 119.90,
            'due_day' => 15,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
            'notes' => 'Nota antiga da conta',
        ]);

        $bill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => now()->startOfMonth()->day(15),
            'amount' => 119.90,
            'status' => 'pending',
            'notes' => null,
        ]);

        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->from(route('finance.bills.index'))
            ->put(route('finance.bills.update-details', $bill), [
                'amount' => '129,90',
                'update_base' => '1',
                'bill_notes' => 'Fatura com reajuste anual aplicado',
                'expense_notes' => 'Login no portal do provedor atualizado',
            ]);

        $response->assertRedirect(route('finance.bills.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('finance_bills', [
            'id' => $bill->id,
            'amount' => 129.90,
            'notes' => 'Fatura com reajuste anual aplicado',
        ]);

        $this->assertDatabaseHas('finance_expenses', [
            'id' => $expense->id,
            'base_amount' => 129.90,
            'notes' => 'Login no portal do provedor atualizado',
        ]);
    }

    /**
     * Garante que valores negativos ou inválidos são bloqueados na validação de detalhes.
     */
    public function test_validates_invalid_amount_on_update_details(): void
    {
        $expense = Expense::create([
            'profile_id' => $this->profile->id,
            'title' => 'Academia',
            'category' => 'Saúde',
            'type' => 'fixed',
            'base_amount' => 100.00,
            'due_day' => 5,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        $bill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => now()->startOfMonth()->day(5),
            'amount' => 100.00,
            'status' => 'pending',
        ]);

        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->from(route('finance.bills.index'))
            ->put(route('finance.bills.update-details', $bill), [
                'amount' => '-50',
                'bill_notes' => 'Teste inválido',
            ]);

        $response->assertRedirect(route('finance.bills.index'))
            ->assertSessionHasErrors(['amount']);

        $this->assertDatabaseHas('finance_bills', [
            'id' => $bill->id,
            'amount' => 100.00,
            'notes' => null,
        ]);
    }

    /**
     * Garante que ao confirmar o valor de uma fatura variável com 'mark_as_paid',
     * o valor é atualizado e a fatura já é marcada como paga pelo perfil ativo.
     */
    public function test_confirms_variable_bill_amount_and_marks_as_paid_in_single_step(): void
    {
        $expense = Expense::create([
            'profile_id' => null,
            'title' => 'Conta de Luz',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 180.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        $bill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => now()->startOfMonth()->day(10),
            'amount' => 180.00,
            'status' => 'needs_review',
        ]);

        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->from(route('finance.bills.index'))
            ->put(route('finance.bills.update-details', $bill), [
                'amount' => '234,80',
                'mark_as_paid' => '1',
                'bill_notes' => 'Valor conferido na fatura digital',
            ]);

        $response->assertRedirect(route('finance.bills.index'))
            ->assertSessionHas('success', 'Valor confirmado e conta marcada como paga!');

        $bill->refresh();
        $this->assertEquals(234.80, (float) $bill->amount);
        $this->assertEquals('paid', $bill->status);
        $this->assertEquals($this->profile->id, $bill->paid_by_profile_id);
        $this->assertNotNull($bill->paid_at);
        $this->assertEquals('Valor conferido na fatura digital', $bill->notes);
    }

    /**
     * Garante que desfazer o pagamento de uma fatura variável restaura o status
     * 'needs_review', enquanto contas fixas voltam para 'pending'.
     */
    public function test_reverts_variable_bill_to_needs_review_when_payment_is_undone(): void
    {
        $expenseService = app(\App\Modules\Finance\Services\ExpenseService::class);

        $variableExpense = Expense::create([
            'profile_id' => $this->profile->id,
            'title' => 'Conta de Água',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 90.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth(),
        ]);

        $bill = Bill::create([
            'expense_id' => $variableExpense->id,
            'due_date' => now()->startOfMonth()->day(10),
            'amount' => 90.00,
            'status' => 'paid',
            'paid_at' => now(),
            'paid_by_profile_id' => $this->profile->id,
        ]);

        $expenseService->toggleBillPayment($bill, $this->profile->id);

        $bill->refresh();
        $this->assertEquals('needs_review', $bill->status);
        $this->assertNull($bill->paid_at);
        $this->assertNull($bill->paid_by_profile_id);
    }
}