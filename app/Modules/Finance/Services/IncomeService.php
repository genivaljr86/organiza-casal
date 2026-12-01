<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Income;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Serviço responsável pelas regras de negócio das receitas do casal:
 * cadastro de rendas fixas ou esporádicas (one_off), consulta mensal filtrada por escopo,
 * reajuste salarial com preservação de histórico e encerramento de fontes de renda.
 */
class IncomeService
{
    /**
     * Cria uma nova receita (fixa recorrente ou esporádica avulsa).
     *
     * @param array<string, mixed> $data Dados validados da receita
     * @return Income Registro de receita criado
     */
    public function createIncome(array $data): Income
    {
        $startDate = Carbon::parse($data['start_date'])->startOfMonth();

        // Para receitas esporádicas (one_off), a vigência começa e termina no próprio mês
        $endDate = ($data['type'] ?? 'fixed') === 'one_off'
            ? $startDate->copy()->endOfMonth()
            : (!empty($data['end_date']) ? Carbon::parse($data['end_date'])->endOfMonth() : null);

        return Income::create([
            'profile_id' => $data['profile_id'] ?: null,
            'title' => $data['title'],
            'type' => $data['type'] ?? 'fixed',
            'amount' => $data['amount'],
            'receipt_day' => (int) ($data['receipt_day'] ?? 5),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'is_active' => true,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /**
     * Retorna todas as receitas ativas válidas em um determinado mês,
     * filtradas pelo escopo de visualização ('all', 'mine_and_house' ou 'only_mine').
     *
     * @param Carbon $monthReference Mês de referência para consulta
     * @param string $scope Escopo ativo ('all', 'mine_and_house', 'only_mine')
     * @param int|null $activeProfileId ID do perfil logado na sessão
     * @return Collection<int, Income> Coleção de receitas vigentes no mês
     */
    public function getIncomesForMonth(Carbon $monthReference, string $scope = 'all', ?int $activeProfileId = null): Collection
    {
        $monthStart = $monthReference->copy()->startOfMonth();
        $monthEnd = $monthReference->copy()->endOfMonth();

        return Income::with('profile')
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $monthEnd)
            ->where(function ($q) use ($monthStart) {
                $q->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $monthStart);
            })
            ->when($scope === 'mine_and_house' && $activeProfileId, function ($q) use ($activeProfileId) {
                $q->where(function ($sub) use ($activeProfileId) {
                    $sub->where('profile_id', $activeProfileId)
                        ->orWhereNull('profile_id');
                });
            })
            ->when($scope === 'only_mine' && $activeProfileId, function ($q) use ($activeProfileId) {
                $q->where('profile_id', $activeProfileId);
            })
            ->orderByRaw("CASE WHEN type = 'fixed' THEN 0 ELSE 1 END ASC") // Salários fixos primeiro, extras depois
            ->orderBy('receipt_day', 'asc')
            ->get();
    }

    /**
     * Calcula o valor total de receitas válidas em um mês já aplicando a proporção
     * de 50% para receitas conjuntas da Casa no escopo 'mine_and_house'.
     *
     * @param Carbon $monthReference Mês de referência
     * @param string $scope Escopo ativo ('all', 'mine_and_house', 'only_mine')
     * @param int|null $activeProfileId ID do perfil ativo
     * @return float Soma total das receitas no escopo
     */
    public function getTotalIncomeForMonth(Carbon $monthReference, string $scope = 'all', ?int $activeProfileId = null): float
    {
        $incomes = $this->getIncomesForMonth($monthReference, $scope, $activeProfileId);

        return round((float) $incomes->sum(fn (Income $inc) => $inc->getAmountForScope($scope)), 2);
    }

    /**
     * Reajusta o valor de uma receita fixa a partir de um mês específico sem distorcer o passado:
     * - Se o mês do reajuste for o mesmo mês de início da receita, apenas atualiza o valor;
     * - Se for um mês posterior, encerra o registro antigo no último dia do mês anterior
     *   e cria um novo registro vigente a partir do mês informado.
     *
     * @param Income $income Receita fixa original
     * @param float $newAmount Novo valor líquido
     * @param Carbon $effectiveMonth Mês a partir do qual o novo valor passa a valer
     * @return Income Registro atualizado ou recém-criado com o novo valor
     */
    public function adjustFixedIncome(Income $income, float $newAmount, Carbon $effectiveMonth): Income
    {
        $effectiveStart = $effectiveMonth->copy()->startOfMonth();

        // Caso o reajuste aconteça no próprio mês de início (ou antes), edita diretamente
        if ($income->start_date->copy()->startOfMonth()->gte($effectiveStart)) {
            $income->update(['amount' => $newAmount]);

            return $income;
        }

        return DB::transaction(function () use ($income, $newAmount, $effectiveStart) {
            // Encerra a vigência do valor antigo no último dia do mês anterior ao reajuste
            $previousMonthEnd = $effectiveStart->copy()->subMonth()->endOfMonth();
            $income->update(['end_date' => $previousMonthEnd]);

            // Cria o novo registro vigente a partir do mês do reajuste
            return Income::create([
                'profile_id' => $income->profile_id,
                'title' => $income->title,
                'type' => 'fixed',
                'amount' => $newAmount,
                'receipt_day' => $income->receipt_day,
                'start_date' => $effectiveStart,
                'end_date' => null,
                'is_active' => true,
                'notes' => $income->notes,
            ]);
        });
    }

    /**
     * Encerra uma receita fixa a partir de um mês específico (mantendo meses anteriores intactos)
     * ou desativa completamente caso o encerramento seja no próprio mês de criação.
     *
     * @param Income $income Receita a ser encerrada
     * @param Carbon $stopMonth Mês em que a receita deixa de existir
     */
    public function stopIncomeFromMonth(Income $income, Carbon $stopMonth): void
    {
        $stopStart = $stopMonth->copy()->startOfMonth();

        if ($income->start_date->copy()->startOfMonth()->gte($stopStart) || $income->type === 'one_off') {
            $income->update(['is_active' => false]);

            return;
        }

        $income->update([
            'end_date' => $stopStart->copy()->subMonth()->endOfMonth(),
        ]);
    }
}