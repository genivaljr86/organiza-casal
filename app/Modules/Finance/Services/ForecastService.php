<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ForecastService
{
    public function __construct(
        protected ExpenseService $expenseService
    ) {}

    /**
     * Retorna a projeção financeira mês a mês para os próximos N meses,
     * separando o que é comprometimento real e o que é simulação.
     */
    public function getMonthlyProjection(int $monthsAhead = 12, ?int $profileFilterId = null): Collection
    {
        $projection = collect();
        $baseMonth = now()->startOfMonth();

        // Carrega despesas fixas/variáveis ativas para projetar nos meses futuros
        // mesmo antes de suas faturas serem geradas individualmente
        $recurringExpenses = Expense::whereIn('type', ['fixed', 'variable'])
            ->where('is_active', true)
            ->when($profileFilterId, function ($q) use ($profileFilterId) {
                $q->where(function ($sub) use ($profileFilterId) {
                    $sub->where('profile_id', $profileFilterId)
                        ->orWhereNull('profile_id');
                });
            })
            ->get();

        for ($i = 0; $i < $monthsAhead; $i++) {
            $currentMonth = $baseMonth->copy()->addMonths($i);
            $monthKey = $currentMonth->format('Y-m');

            // 1. Faturas reais já existentes nesse mês (parceladas + recorrentes já geradas)
            $realBills = Bill::with('expense')
                ->whereYear('due_date', $currentMonth->year)
                ->whereMonth('due_date', $currentMonth->month)
                ->whereHas('expense', function ($q) use ($profileFilterId) {
                    $q->where('is_simulation', false);
                    if ($profileFilterId) {
                        $q->where(function ($sub) use ($profileFilterId) {
                            $sub->where('profile_id', $profileFilterId)
                                ->orWhereNull('profile_id');
                        });
                    }
                })
                ->get();

            $realTotal = $realBills->sum('amount');

            // 2. Soma estimativa das recorrentes que ainda não têm fatura gerada nesse mês futuro
            $generatedExpenseIds = $realBills->pluck('expense_id')->toArray();
            $projectedRecurringTotal = $recurringExpenses
                ->where('is_simulation', false)
                ->filter(fn ($exp) => $exp->start_date->lte($currentMonth->copy()->endOfMonth()))
                ->whereNotIn('id', $generatedExpenseIds)
                ->sum('base_amount');

            // 3. Faturas de simulações salvas para esse mês
            $simulatedBills = Bill::with('expense')
                ->whereYear('due_date', $currentMonth->year)
                ->whereMonth('due_date', $currentMonth->month)
                ->whereHas('expense', function ($q) use ($profileFilterId) {
                    $q->where('is_simulation', true);
                    if ($profileFilterId) {
                        $q->where(function ($sub) use ($profileFilterId) {
                            $sub->where('profile_id', $profileFilterId)
                                ->orWhereNull('profile_id');
                        });
                    }
                })
                ->get();

            $simulatedTotal = $simulatedBills->sum('amount');

            $projection->push([
                'month_key' => $monthKey,
                'label' => ucfirst($currentMonth->translatedFormat('M/Y')),
                'real_total' => round($realTotal + $projectedRecurringTotal, 2),
                'simulated_total' => round($simulatedTotal, 2),
                'combined_total' => round($realTotal + $projectedRecurringTotal + $simulatedTotal, 2),
                'installments_count' => $realBills->filter(fn ($b) => $b->expense->type === 'installment')->count(),
            ]);
        }

        return $projection;
    }

    /**
     * Transforma uma despesa simulada em uma compra real!
     */
    public function promoteSimulationToReal(Expense $simulation): Expense
    {
        $simulation->update(['is_simulation' => false]);
        return $simulation;
    }
}