<?php

namespace App\Modules\Finance\Observers;

use App\Core\Services\GoogleCalendarService;
use App\Modules\Finance\Models\Bill;

/**
 * Observa alterações no ciclo de vida das faturas (Bill)
 * para manter o Google Agenda sincronizado automaticamente.
 */
class BillObserver
{
    public function __construct(
        protected GoogleCalendarService $calendarService
    ) {}

    public function created(Bill $bill): void
    {
        $this->calendarService->syncBill($bill);
    }

    public function updated(Bill $bill): void
    {
        if ($bill->wasChanged(['status', 'due_date', 'amount', 'installment_number'])) {
            $this->calendarService->syncBill($bill);
        }
    }

    public function deleting(Bill $bill): void
    {
        $this->calendarService->deleteBillEvent($bill);
    }
}