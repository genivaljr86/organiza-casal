<?php

namespace Tests\Feature\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes de feature do Modal de Detalhes da Fatura (#billDetailModal),
 * validando a integração completa entre HTML renderizado, gatilhos da tabela,
 * endpoint JSON e fluxos de edição normal e confirmação de pagamento variável.
 */
class BillDetailModalFeatureTest extends TestCase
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
     * Garante que a view de contas renderiza a estrutura completa do #billDetailModal
     * com todos os IDs exigidos pelo JS e os gatilhos corretos para faturas normais e variáveis.
     */
    public function test_renders_bill_detail_modal_structure_and_triggers_in_bills_view(): void
    {
        // 1. Conta fixa (pending) -> botão de pagar submete direto; título e lápis abrem modal normal
        $fixedExpense = Expense::create([
            'profile_id' => $this->profile->id,
            'title' => 'Internet Fibra',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 119.90,
            'due_day' => 10,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        $fixedBill = Bill::create([
            'expense_id' => $fixedExpense->id,
            'due_date' => now()->startOfMonth()->day(10),
            'amount' => 119.90,
            'status' => 'pending',
        ]);

        // 2. Conta variável (needs_review) -> botão de pagar abre modal com { confirmPayment: true }
        $variableExpense = Expense::create([
            'profile_id' => null,
            'title' => 'Energia Celesc',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 180.00,
            'due_day' => 15,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        $variableBill = Bill::create([
            'expense_id' => $variableExpense->id,
            'due_date' => now()->startOfMonth()->day(15),
            'amount' => 180.00,
            'status' => 'needs_review',
        ]);

        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->get(route('finance.bills.index'));

        $response->assertOk();

        // Verifica todos os elementos estruturais obrigatórios do modal único no HTML
        foreach ([
            'id="billDetailModal"',
            'id="bdTitle"',
            'id="bdCategory"',
            'id="bdType"',
            'id="bdDueDate"',
            'id="bdOwnerBadge"',
            'id="bdStatusBox"',
            'id="bdStatusText"',
            'id="bdTogglePayBtn"',
            'id="bdReviewPayBanner"',
            'id="bdUpdateForm"',
            'id="bdMarkAsPaid"',
            'id="bdAmount"',
            'id="bdBillNotes"',
            'id="bdExpenseNotes"',
            'id="bdSubmitBtn"',
            'id="bdTogglePayForm"',
            'id="bdDestroyForm"',
        ] as $expectedElement) {
            $response->assertSee($expectedElement, false);
        }

        // Verifica os gatilhos na tabela para abertura normal e confirmação de pagamento variável
        $response->assertSee("openBillDetailModal({$fixedBill->id})", false);
        $response->assertSee("openBillDetailModal({$variableBill->id})", false);
        $response->assertSee("openBillDetailModal({$variableBill->id}, { confirmPayment: true })", false);
    }

    /**
     * Valida o ciclo completo via HTTP: carregar JSON do modal, editar notas/valor
     * no modo normal (mantendo pendente) e confirmar valor + pagar no modo variável.
     */
    public function test_executes_normal_edit_and_variable_confirm_payment_flows_end_to_end(): void
    {
        $expense = Expense::create([
            'profile_id' => null,
            'title' => 'Conta de Água',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 90.00,
            'due_day' => 12,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
            'notes' => 'Matrícula Casan',
        ]);

        $bill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => now()->startOfMonth()->day(12),
            'amount' => 90.00,
            'status' => 'needs_review',
        ]);

        // Passo 1: Modal busca os dados da fatura via GET JSON
        $this->withSession(['active_profile_id' => $this->profile->id])
            ->getJson(route('finance.bills.show', $bill))
            ->assertOk()
            ->assertJsonFragment([
                'id' => $bill->id,
                'title' => 'Conta de Água',
                'status' => 'needs_review',
                'expense_notes' => 'Matrícula Casan',
                'update_url' => route('finance.bills.update-details', $bill),
                'toggle_pay_url' => route('finance.bills.toggle-pay', $bill),
                'destroy_expense_url' => route('finance.expenses.destroy', $expense),
            ]);

        // Passo 2: Edição normal pelo modal (mark_as_paid = 0) -> atualiza valor/notas e passa para 'pending'
        $this->withSession(['active_profile_id' => $this->profile->id])
            ->from(route('finance.bills.index'))
            ->put(route('finance.bills.update-details', $bill), [
                'amount' => '105,50',
                'mark_as_paid' => '0',
                'bill_notes' => 'Fatura conferida, aguardando vencimento',
                'expense_notes' => 'Matrícula Casan atualizada',
            ])
            ->assertRedirect(route('finance.bills.index'))
            ->assertSessionHas('success', 'Detalhes da conta atualizados!');

        $bill->refresh();
        $this->assertEquals(105.50, (float) $bill->amount);
        $this->assertEquals('pending', $bill->status);
        $this->assertEquals('Fatura conferida, aguardando vencimento', $bill->notes);

        // Passo 3: Reverte para needs_review e executa o fluxo "Confirmar Valor e Pagar" (mark_as_paid = 1)
        $bill->update(['status' => 'needs_review']);

        $this->withSession(['active_profile_id' => $this->profile->id])
            ->from(route('finance.bills.index'))
            ->put(route('finance.bills.update-details', $bill), [
                'amount' => '112,30',
                'mark_as_paid' => '1',
                'bill_notes' => 'Pago com valor atualizado',
                'expense_notes' => 'Matrícula Casan atualizada',
            ])
            ->assertRedirect(route('finance.bills.index'))
            ->assertSessionHas('success', 'Valor confirmado e conta marcada como paga!');

        $bill->refresh();
        $this->assertEquals(112.30, (float) $bill->amount);
        $this->assertEquals('paid', $bill->status);
        $this->assertEquals($this->profile->id, $bill->paid_by_profile_id);
        $this->assertNotNull($bill->paid_at);
    }
}