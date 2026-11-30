<?php

namespace Tests\Unit\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Services\ExpenseService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes unitários do serviço ExpenseService.
 * Valida datas seguras de vencimento, geração atômica de parcelamentos,
 * criação sob demanda de contas variáveis e alternância de pagamento.
 */
class ExpenseServiceTest extends TestCase
{
    use RefreshDatabase;

    private ExpenseService $service;

    /**
     * Instancia o serviço antes da execução de cada caso de teste.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ExpenseService();
    }

    /**
     * Garante que vencimentos configurados para o dia 31 sejam ajustados para o último dia
     * válido do mês (ex: 28 de fevereiro), sem transbordar para março.
     */
    public function test_resolves_safe_due_date_without_overflowing_february(): void
    {
        $february = Carbon::create(2026, 2, 1);
        $dueDate = $this->service->resolveDueDate($february, 31);

        $this->assertEquals('2026-02-28', $dueDate->format('Y-m-d'));
    }

    /**
     * Verifica se o cadastro de uma despesa parcelada cria todas as N faturas futuras
     * numeradas sequencialmente e com vencimentos nos meses corretos.
     */
    public function test_creates_all_installment_bills_atomically(): void
    {
        $expense = $this->service->createExpense([
            'profile_id' => null,
            'title' => 'Geladeira',
            'category' => 'Casa',
            'type' => 'installment',
            'base_amount' => 350.00,
            'total_installments' => 4,
            'due_day' => 15,
            'start_date' => '2026-01-01',
        ]);

        $this->assertDatabaseCount('finance_bills', 4);
        $this->assertEquals([1, 2, 3, 4], $expense->bills()->pluck('installment_number')->toArray());
        $this->assertEquals(
            '2026-04-15',
            $expense->bills()->orderBy('installment_number', 'desc')->first()->due_date->format('Y-m-d')
        );
    }

    /**
     * Valida a geração sob demanda (Lazy Generation) de contas variáveis com status 'needs_review',
     * a idempotência (não duplicar ao chamar duas vezes) e a atualização de valor e base_amount.
     */
    public function test_generates_variable_bill_with_needs_review_status_and_updates_amount(): void
    {
        $expense = $this->service->createExpense([
            'profile_id' => null,
            'title' => 'Energia Celesc',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 180.00,
            'due_day' => 20,
            'start_date' => '2026-01-01',
        ]);

        // Executa duas vezes para fevereiro para assegurar idempotência
        $targetMonth = Carbon::create(2026, 2, 1);
        $this->service->ensureRecurringBillsForMonth($targetMonth);
        $this->service->ensureRecurringBillsForMonth($targetMonth);

        $febBill = $expense->bills()->whereMonth('due_date', 2)->first();

        $this->assertNotNull($febBill);
        $this->assertEquals('needs_review', $febBill->status);
        $this->assertEquals(1, $expense->bills()->whereMonth('due_date', 2)->count());

        // Confirma o valor real da fatura e atualiza a estimativa padrão para os meses futuros
        $this->service->updateBillAmount($febBill, 215.50, true);
        $febBill->refresh();
        $expense->refresh();

        $this->assertEquals('pending', $febBill->status);
        $this->assertEquals(215.50, (float) $febBill->amount);
        $this->assertEquals(215.50, (float) $expense->base_amount);
    }

    /**
     * Verifica se o toggle de pagamento registra o perfil pagador e a data/hora,
     * e limpa ambos os campos ao desfazer a baixa.
     */
    public function test_toggles_bill_payment_recording_payer_profile(): void
    {
        $profile = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        $expense = $this->service->createExpense([
            'profile_id' => null,
            'title' => 'Água',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 90.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth()->format('Y-m-d'),
        ]);

        $bill = $expense->bills()->first();

        // Marca a fatura como paga
        $this->service->toggleBillPayment($bill, $profile->id);
        $bill->refresh();

        $this->assertEquals('paid', $bill->status);
        $this->assertEquals($profile->id, $bill->paid_by_profile_id);
        $this->assertNotNull($bill->paid_at);

        // Desfaz o pagamento
        $this->service->toggleBillPayment($bill, $profile->id);
        $bill->refresh();

        $this->assertEquals('pending', $bill->status);
        $this->assertNull($bill->paid_by_profile_id);
        $this->assertNull($bill->paid_at);
    }
}