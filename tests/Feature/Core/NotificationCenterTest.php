<?php

namespace Tests\Feature\Core;

use App\Core\Models\Profile;
use App\Core\Models\ProfileNotification;
use App\Core\Services\NotificationCenterService;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes funcionais do Centro de Notificações por perfil,
 * validando deduplicação, escopo por perfil (Casa vs Individual),
 * limpeza automática após pagamento/exclusão e endpoints de leitura.
 */
class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    protected Profile $genival;
    protected Profile $parceira;
    protected NotificationCenterService $notificationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->genival = Profile::create([
            'name' => 'Genival Jr',
            'badge_color' => '#0d6efd',
        ]);

        $this->parceira = Profile::create([
            'name' => 'Julia',
            'badge_color' => '#e50914',
        ]);

        $this->notificationService = app(NotificationCenterService::class);
    }

    /**
     * Garante que contas da Casa notificam ambos os perfis, enquanto contas
     * individuais notificam apenas o dono, sem duplicar ao re-sincronizar.
     */
    public function test_syncs_finance_notifications_respecting_profile_scope_and_deduplication(): void
    {
        // 1. Conta compartilhada da Casa (atrasada) -> deve ir para os 2 perfis
        $sharedExpense = Expense::create([
            'profile_id' => null,
            'title' => 'Aluguel',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 2000.00,
            'due_day' => 5,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        $sharedBill = Bill::create([
            'expense_id' => $sharedExpense->id,
            'due_date' => today()->subDays(2),
            'amount' => 2000.00,
            'status' => 'pending',
        ]);

        // 2. Conta individual do Genival (vencendo amanhã) -> apenas para Genival
        $personalExpense = Expense::create([
            'profile_id' => $this->genival->id,
            'title' => 'Academia',
            'category' => 'Saúde',
            'type' => 'fixed',
            'base_amount' => 120.00,
            'due_day' => 15,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        $personalBill = Bill::create([
            'expense_id' => $personalExpense->id,
            'due_date' => today()->addDay(),
            'amount' => 120.00,
            'status' => 'pending',
        ]);

        // Re-sincroniza propositalmente para garantir que não cria duplicatas
        $this->notificationService->syncFinanceNotifications();

        $this->assertEquals(2, ProfileNotification::where('profile_id', $this->genival->id)->count());
        $this->assertEquals(1, ProfileNotification::where('profile_id', $this->parceira->id)->count());

        $this->assertDatabaseHas('profile_notifications', [
            'profile_id' => $this->genival->id,
            'dedupe_key' => "bill_overdue_{$sharedBill->id}",
            'type' => 'overdue',
        ]);

        $this->assertDatabaseHas('profile_notifications', [
            'profile_id' => $this->genival->id,
            'dedupe_key' => "bill_due_soon_{$personalBill->id}",
            'type' => 'due_soon',
        ]);

        $this->assertDatabaseMissing('profile_notifications', [
            'profile_id' => $this->parceira->id,
            'dedupe_key' => "bill_due_soon_{$personalBill->id}",
        ]);
    }

    /**
     * Garante que marcar como vistas zera o contador do sino (seen_at) sem
     * marcar os itens como lidos (read_at), e abrir um item marca read_at e redireciona.
     */
    public function test_marks_notifications_as_seen_and_opens_target_bill_url(): void
    {
        $expense = Expense::create([
            'profile_id' => $this->genival->id,
            'title' => 'Internet Fibra',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 119.90,
            'due_day' => 10,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        $bill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today()->subDay(),
            'amount' => 119.90,
            'status' => 'pending',
        ]);

        $notif = ProfileNotification::where('profile_id', $this->genival->id)
            ->where('dedupe_key', "bill_overdue_{$bill->id}")
            ->firstOrFail();

        $this->assertNull($notif->seen_at);
        $this->assertNull($notif->read_at);

        // 1. Abrir o sino marca todas como vistas (apaga bolinha vermelha)
        $this->withSession(['active_profile_id' => $this->genival->id])
            ->postJson(route('notifications.mark-seen'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $notif->refresh();
        $this->assertNotNull($notif->seen_at);
        $this->assertNull($notif->read_at);

        // 2. Clicar no item marca read_at e redireciona para o mês/modal da fatura
        $openResponse = $this->withSession(['active_profile_id' => $this->genival->id])
            ->get(route('notifications.open', $notif));

        $openResponse->assertRedirect($notif->action_url);
        $notif->refresh();
        $this->assertNotNull($notif->read_at);
    }

    /**
     * Garante que pagar uma fatura ou excluir a despesa remove automaticamente
     * as notificações vinculadas e trata graciosamente notificações órfãs.
     */
    public function test_cleans_up_notifications_when_bill_is_paid_or_expense_deleted(): void
    {
        $expense = Expense::create([
            'profile_id' => $this->genival->id,
            'title' => 'Cartão Nubank',
            'category' => 'Cartão de Crédito',
            'type' => 'variable',
            'base_amount' => 850.00,
            'due_day' => 12,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        $bill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today()->addDay(),
            'amount' => 850.00,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('profile_notifications', [
            'profile_id' => $this->genival->id,
            'dedupe_key' => "bill_due_soon_{$bill->id}",
        ]);

        // Ao marcar como paga via observer, a notificação deve sumir automaticamente
        $bill->update(['status' => 'paid', 'paid_at' => now()]);

        $this->assertDatabaseMissing('profile_notifications', [
            'profile_id' => $this->genival->id,
            'dedupe_key' => "bill_due_soon_{$bill->id}",
        ]);

        // Recria uma fatura atrasada e exclui a despesa inteira -> observer deleted limpa tudo
        $bill2 = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today()->subDay(),
            'amount' => 850.00,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('profile_notifications', [
            'dedupe_key' => "bill_overdue_{$bill2->id}",
        ]);

        $expense->delete();

        $this->assertDatabaseMissing('profile_notifications', [
            'dedupe_key' => "bill_overdue_{$bill2->id}",
        ]);
    }

    /**
     * Garante que faturas com status 'needs_review' não geram notificações próprias
     * de confirmação de valor, seguindo apenas as regras padrão de atraso ou vencimento próximo.
     */
    public function test_does_not_generate_separate_notifications_for_needs_review_bills(): void
    {
        $expense = Expense::create([
            'profile_id' => $this->genival->id,
            'title' => 'Conta de Água',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 95.00,
            'due_day' => 10,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        // 1. Fatura variável futura (daqui a 15 dias) -> Nenhuma notificação
        $futureReviewBill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today()->addDays(15),
            'amount' => 95.00,
            'status' => 'needs_review',
        ]);

        // 2. Fatura variável atrasada -> Notifica apenas como 'overdue', sem 'bill_review_'
        $overdueReviewBill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today()->subDay(),
            'amount' => 95.00,
            'status' => 'needs_review',
        ]);

        $this->assertDatabaseMissing('profile_notifications', [
            'profile_id' => $this->genival->id,
            'type' => 'needs_review',
        ]);

        $this->assertDatabaseMissing('profile_notifications', [
            'profile_id' => $this->genival->id,
            'dedupe_key' => "bill_review_{$futureReviewBill->id}",
        ]);

        $this->assertDatabaseHas('profile_notifications', [
            'profile_id' => $this->genival->id,
            'dedupe_key' => "bill_overdue_{$overdueReviewBill->id}",
            'type' => 'overdue',
        ]);
    }
}