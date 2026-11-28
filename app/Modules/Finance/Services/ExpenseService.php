<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ExpenseService
{
    /**
     * Calcula a data de vencimento segura para um mês/ano específico,
     * evitando que dia 31 em fevereiro vire março.
     */
    public function resolveDueDate(Carbon $monthReference, int $dueDay): Carbon
    {
        $maxDayInMonth = $monthReference->daysInMonth;
        $safeDay = min($dueDay, $maxDayInMonth);

        return $monthReference->copy()->day($safeDay)->startOfDay();
    }

    /**
     * Cria uma nova despesa (fixa, variável, parcelada ou simulação)
     * e gera suas respectivas faturas (bills).
     */
    public function createExpense(array $data): Expense
    {
        return DB::transaction(function () use ($data) {
            $startDate = Carbon::parse($data['start_date'])->startOfMonth();
            $isSimulation = (bool) ($data['is_simulation'] ?? false);

            $expense = Expense::create([
                'profile_id' => $data['profile_id'] ?: null,
                'title' => $data['title'],
                'category' => $data['category'] ?? 'Geral',
                'type' => $data['type'],
                'base_amount' => $data['base_amount'],
                'total_installments' => $data['type'] === 'installment' ? (int) $data['total_installments'] : null,
                'due_day' => (int) $data['due_day'],
                'start_date' => $startDate,
                'is_active' => true,
                'is_simulation' => $isSimulation,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($expense->type === 'installment') {
                $this->generateInstallmentBills($expense, $startDate);
            } else {
                // Para fixa ou variável, gera a primeira fatura no mês de início
                $this->ensureBillExistsForMonth($expense, $startDate);
            }

            return $expense;
        });
    }

    /**
     * Gera todas as N parcelas futuras de uma compra parcelada.
     */
    protected function generateInstallmentBills(Expense $expense, Carbon $startDate): void
    {
        for ($i = 1; $i <= $expense->total_installments; $i++) {
            $targetMonth = $startDate->copy()->addMonths($i - 1);
            $dueDate = $this->resolveDueDate($targetMonth, $expense->due_day);

            Bill::create([
                'expense_id' => $expense->id,
                'installment_number' => $i,
                'due_date' => $dueDate,
                'amount' => $expense->base_amount,
                'status' => 'pending',
            ]);
        }
    }

    /**
     * Garante que todas as despesas fixas e variáveis ativas possuam
     * uma fatura gerada para o mês solicitado (Lazy Generation).
     */
    public function ensureRecurringBillsForMonth(Carbon $monthReference): void
    {
        $monthStart = $monthReference->copy()->startOfMonth();
        $monthEnd = $monthReference->copy()->endOfMonth();

        $recurringExpenses = Expense::whereIn('type', ['fixed', 'variable'])
            ->where('is_active', true)
            ->where('is_simulation', false)
            ->whereDate('start_date', '<=', $monthEnd)
            ->get();

        foreach ($recurringExpenses as $expense) {
            $this->ensureBillExistsForMonth($expense, $monthStart);
        }
    }

    /**
     * Cria a fatura do mês para uma despesa recorrente caso ainda não exista.
     */
    public function ensureBillExistsForMonth(Expense $expense, Carbon $monthStart): Bill
    {
        $existing = Bill::where('expense_id', $expense->id)
            ->whereYear('due_date', $monthStart->year)
            ->whereMonth('due_date', $monthStart->month)
            ->first();

        if ($existing) {
            return $existing;
        }

        // Se for conta variável, nasce com status 'needs_review' para alertar o casal!
        $initialStatus = $expense->type === 'variable' ? 'needs_review' : 'pending';

        return Bill::create([
            'expense_id' => $expense->id,
            'installment_number' => null,
            'due_date' => $this->resolveDueDate($monthStart, $expense->due_day),
            'amount' => $expense->base_amount,
            'status' => $initialStatus,
        ]);
    }

    /**
     * Atualiza o valor de uma fatura variável e muda o status para 'pending'
     * (ou mantém 'paid' se já foi paga).
     */
    public function updateBillAmount(Bill $bill, float $newAmount, bool $updateBaseEstimate = false): Bill
    {
        $bill->amount = $newAmount;

        if ($bill->status === 'needs_review') {
            $bill->status = 'pending';
        }

        $bill->save();

        // Opcional: atualiza o valor estimado padrão para os próximos meses
        if ($updateBaseEstimate) {
            $bill->expense->update(['base_amount' => $newAmount]);
        }

        return $bill;
    }

    /**
     * Marca uma fatura como paga (ou desfaz o pagamento).
     */
    public function toggleBillPayment(Bill $bill, int $profileId): Bill
    {
        if ($bill->status === 'paid') {
            $bill->update([
                'status' => $bill->expense->type === 'variable' && $bill->amount == 0 ? 'needs_review' : 'pending',
                'paid_at' => null,
                'paid_by_profile_id' => null,
            ]);
        } else {
            $bill->update([
                'status' => 'paid',
                'paid_at' => now(),
                'paid_by_profile_id' => $profileId,
            ]);
        }

        return $bill;
    }
}