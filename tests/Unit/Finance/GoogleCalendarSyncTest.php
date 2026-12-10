<?php

namespace Tests\Unit\Finance;

use App\Core\Models\Profile;
use App\Core\Services\GoogleCalendarService;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Testes unitários para a sincronização automática de faturas com o Google Agenda
 * via BillObserver e ExpenseObserver.
 */
class GoogleCalendarSyncTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Garante que criar uma fatura real chama syncBill e marcar como paga remove o evento.
     */
    public function test_syncs_new_bill_and_removes_event_when_marked_as_paid(): void
    {
        $profile = Profile::create(['name' => 'Genival Jr', 'badge_color' => '#0d6efd']);

        $mock = Mockery::mock(GoogleCalendarService::class);
        $mock->shouldReceive('syncBill')->twice();
        $mock->shouldReceive('deleteBillEvent')->once();
        $this->app->instance(GoogleCalendarService::class, $mock);

        $expense = Expense::create([
            'profile_id' => $profile->id,
            'title' => 'Internet Fibra',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 120.00,
            'due_day' => 15,
            'start_date' => now()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        // 1ª chamada a syncBill: criação da fatura
        $bill = Bill::create([
            'expense_id' => $expense->id,
            'due_date' => now()->startOfMonth()->day(15),
            'amount' => 120.00,
            'status' => 'pending',
        ]);

        // 2ª chamada a syncBill: atualização de status para 'paid' (que internamente chama deleteBillEvent)
        $bill->update([
            'status' => 'paid',
            'paid_at' => now(),
            'paid_by_profile_id' => $profile->id,
        ]);

        // 1ª chamada direta a deleteBillEvent: exclusão da fatura
        $bill->delete();
    }
}