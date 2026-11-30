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
    public function getMonthlyProjection(int $months = 12, ?int $profileId = null): Collection
    {
        $scope = $profileId ? 'mine_and_house' : 'all';
        $projection = collect();
        $startMonth = now()->startOfMonth();

        for ($i = 0; $i < $months; $i++) {
            $targetMonth = $startMonth->copy()->addMonths($i);

            // Garante que contas fixas/variáveis reais existam para o mês projetado
            $this->expenseService->ensureRecurringBillsForMonth($targetMonth);

            // 1. Faturas reais do mês
            $realBills = Bill::with('expense')
                ->whereYear('due_date', $targetMonth->year)
                ->whereMonth('due_date', $targetMonth->month)
                ->whereHas('expense', function ($q) use ($profileId) {
                    $q->where('is_simulation', false);
                    if ($profileId) {
                        $q->where(fn ($sub) => $sub->where('profile_id', $profileId)->orWhereNull('profile_id'));
                    }
                })
                ->get();

            $realTotal = $realBills->sum(fn (Bill $bill) => $bill->getAmountForScope($scope));

            // 2. Cenários simulados salvos (expenses com is_simulation = true)
            $simulatedExpenses = Expense::where('is_simulation', true)
                ->when($profileId, function ($q) use ($profileId) {
                    $q->where(fn ($sub) => $sub->where('profile_id', $profileId)->orWhereNull('profile_id'));
                })
                ->get();

            $simulatedTotal = $simulatedExpenses->sum(function (Expense $exp) use ($targetMonth, $scope) {
                $expStart = $exp->start_date->copy()->startOfMonth();
                if ($targetMonth->lt($expStart)) {
                    return 0;
                }

                $monthsDiff = $expStart->diffInMonths($targetMonth);

                if ($exp->type === 'installment' && $monthsDiff >= $exp->total_installments) {
                    return 0;
                }

                $amount = (float) $exp->base_amount;

                if ($scope === 'mine_and_house' && is_null($exp->profile_id)) {
                    return round($amount / 2, 2);
                }

                return $amount;
            });

            $projection->push([
                'month_key' => $targetMonth->format('Y-m'),
                'label' => ucfirst($targetMonth->translatedFormat('M/Y')),
                'real_total' => round((float) $realTotal, 2),
                'simulated_total' => round((float) $simulatedTotal, 2),
                'combined_total' => round((float) ($realTotal + $simulatedTotal), 2),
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