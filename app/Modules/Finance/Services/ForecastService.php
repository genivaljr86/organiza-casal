<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Illuminate\Support\Collection;

/**
 * Serviço responsável pela projeção financeira futura (Simulador de Impacto)
 * e pela conversão de cenários simulados em despesas reais do casal.
 */
class ForecastService
{
    public function __construct(
        protected ExpenseService $expenseService,
        protected IncomeService $incomeService
    ) {}

    /**
     * Retorna a projeção financeira mês a mês para os próximos N meses,
     * separando receitas previstas, comprometimento real, cenários simulados e saldo livre.
     * Quando $profileId é informado, aplica o escopo 'mine_and_house' (50% das contas/rendas da Casa).
     *
     * @param int $months Quantidade de meses futuros a projetar (padrão: 12)
     * @param int|null $profileId ID do perfil ativo (null = Orçamento Total da Casa)
     * @return Collection<int, array<string, mixed>> Lista mensal com totais de despesas, receitas e saldo livre
     */
    public function getMonthlyProjection(int $months = 12, ?int $profileId = null): Collection
    {
        $scope = $profileId ? 'mine_and_house' : 'all';
        $projection = collect();
        $startMonth = now()->startOfMonth();

        for ($i = 0; $i < $months; $i++) {
            $targetMonth = $startMonth->copy()->addMonths($i);

            // Garante que contas fixas e variáveis reais ativas existam no mês projetado
            $this->expenseService->ensureRecurringBillsForMonth($targetMonth);

            // 1. Soma das faturas reais do mês (excluindo simulações)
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

            // 2. Soma dos cenários simulados salvos (expenses com is_simulation = true)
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

                // Para compras parceladas simuladas, para de somar após a última parcela
                if ($exp->type === 'installment' && $monthsDiff >= $exp->total_installments) {
                    return 0;
                }

                $amount = (float) $exp->base_amount;

                // Contas compartilhadas da casa entram pela metade no escopo individual + casa
                if ($scope === 'mine_and_house' && is_null($exp->profile_id)) {
                    return round($amount / 2, 2);
                }

                return $amount;
            });

            // 3. Soma das receitas vigentes no mês projetado e cálculo do saldo livre
            $incomeTotal = $this->incomeService->getTotalIncomeForMonth($targetMonth, $scope, $profileId);
            $combinedTotal = round((float) ($realTotal + $simulatedTotal), 2);
            $freeBalance = round((float) ($incomeTotal - $combinedTotal), 2);

            $projection->push([
                'month_key' => $targetMonth->format('Y-m'),
                'label' => ucfirst($targetMonth->translatedFormat('M/Y')),
                'real_total' => round((float) $realTotal, 2),
                'simulated_total' => round((float) $simulatedTotal, 2),
                'combined_total' => $combinedTotal,
                'income_total' => $incomeTotal,
                'free_balance' => $freeBalance,
            ]);
        }

        return $projection;
    }

    /**
     * Efetiva uma despesa simulada, transformando-a em uma conta real no orçamento.
     *
     * @param Expense $simulation Cenário salvo no simulador
     * @return Expense Despesa já marcada como real (is_simulation = false)
     */
    public function promoteSimulationToReal(Expense $simulation): Expense
    {
        $simulation->update(['is_simulation' => false]);

        return $simulation;
    }
}