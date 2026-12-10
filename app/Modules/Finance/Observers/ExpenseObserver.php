<?php

namespace App\Modules\Finance\Observers;

use App\Core\Services\GoogleCalendarService;
use App\Modules\Finance\Models\Expense;

/**
 * Observa mudanças no contrato da despesa (Expense), sincronizando suas faturas
 * quando uma simulação é efetivada ou removendo eventos ao excluir a despesa.
 */
class ExpenseObserver
{
    public function __construct(
        protected GoogleCalendarService $calendarService
    ) {}

    public function updated(Expense $expense): void
    {
        if ($expense->wasChanged(['is_simulation', 'title', 'category', 'profile_id', 'notes'])) {
            $expense->bills()->each(fn ($bill) => $this->calendarService->syncBill($bill));
            app(\App\Core\Services\NotificationCenterService::class)->syncFinanceNotifications();
        }
    }

    public function deleting(Expense $expense): void
    {
        $expense->bills()->each(fn ($bill) => $this->calendarService->deleteBillEvent($bill));
    }

    public function deleted(Expense $expense): void
    {
        app(\App\Core\Services\NotificationCenterService::class)->syncFinanceNotifications();
    }
}