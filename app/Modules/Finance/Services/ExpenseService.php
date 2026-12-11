<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Serviço responsável pelas regras de negócio do ciclo de vida das despesas
 * e faturas mensais (criação atômica, parcelamento, geração sob demanda,
 * atualização de contas variáveis e baixa de pagamento).
 */
class ExpenseService
{
    /**
     * Calcula a data de vencimento segura para um mês/ano específico,
     * evitando que dias como 31 em fevereiro transbordem para março.
     *
     * @param Carbon $monthReference Data base do mês desejado
     * @param int $dueDay Dia desejado de vencimento (1 a 31)
     * @return Carbon Data de vencimento ajustada ao limite de dias do mês
     */
    public function resolveDueDate(Carbon $monthReference, int $dueDay): Carbon
    {
        $maxDayInMonth = $monthReference->daysInMonth;
        $safeDay = min($dueDay, $maxDayInMonth);

        return $monthReference->copy()->day($safeDay)->startOfDay();
    }

    /**
     * Cria uma nova despesa (fixa, variável, parcelada ou simulação) de forma atômica
     * e gera suas respectivas faturas iniciais ou parcelas futuras.
     *
     * @param array<string, mixed> $data Dados validados da despesa
     * @return Expense Contrato de despesa criado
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
                // Para fixa ou variável, gera apenas a fatura do mês inicial (os próximos meses nascem sob demanda)
                $this->ensureBillExistsForMonth($expense, $startDate);
            }

            return $expense;
        });
    }

    /**
     * Gera todas as N parcelas futuras de uma compra parcelada a partir do mês de início.
     *
     * @param Expense $expense Contrato da compra parcelada
     * @param Carbon $startDate Mês da primeira parcela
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
     * Garante que todas as despesas fixas e variáveis ativas (não simuladas) possuam
     * uma fatura gerada para o mês solicitado (Lazy Generation).
     *
     * @param Carbon $monthReference Mês que está sendo consultado ou projetado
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
     * Cria a fatura do mês para uma despesa recorrente caso ainda não exista no banco.
     * Contas variáveis nascem com status 'needs_review' para lembrar o casal de lançar o valor real.
     *
     * @param Expense $expense Contrato recorrente
     * @param Carbon $monthStart Primeiro dia do mês alvo
     * @return Bill Fatura existente ou recém-criada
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

        // Contas variáveis nascem aguardando confirmação do valor real da fatura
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
     * Atualiza o valor efetivo de uma fatura e libera o status 'needs_review' para 'pending'.
     * Opcionalmente atualiza o valor estimado padrão do contrato para os meses seguintes.
     *
     * @param Bill $bill Fatura a ser atualizada
     * @param float $newAmount Novo valor confirmado da fatura
     * @param bool $updateBaseEstimate Se true, atualiza também o base_amount do contrato
     * @return Bill Fatura atualizada
     */
    public function updateBillAmount(Bill $bill, float $newAmount, bool $updateBaseEstimate = false): Bill
    {
        $bill->amount = $newAmount;

        if ($bill->status === 'needs_review') {
            $bill->status = 'pending';
        }

        $bill->save();

        // Atualiza o valor base estimado para gerar os próximos meses com o novo patamar
        if ($updateBaseEstimate) {
            $bill->expense->update(['base_amount' => $newAmount]);
        }

        return $bill;
    }

    /**
     * Alterna o estado de pagamento de uma fatura entre paga ('paid') e pendente.
     * Ao desfazer o pagamento de uma variável com valor zerado, retorna para 'needs_review'.
     *
     * @param Bill $bill Fatura alvo
     * @param int $profileId ID do perfil que está registrando ou desfazendo o pagamento
     * @return Bill Fatura atualizada
     */
    public function toggleBillPayment(Bill $bill, int $profileId): Bill
    {
        if ($bill->status === 'paid') {
            $bill->loadMissing('expense');

            $bill->update([
                'status' => $bill->expense->type === 'variable' ? 'needs_review' : 'pending',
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