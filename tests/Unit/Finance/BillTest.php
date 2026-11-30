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
}