<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Models\Profile;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\Income;
use App\Modules\Finance\Services\ExpenseService;
use App\Modules\Finance\Services\IncomeService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Controlador da tela de Controle de Contas e Receitas mensais.
 * Gerencia a visualização mensal das faturas e fontes de renda, cálculo de saldo livre,
 * criação de novas despesas, alternância de pagamento, edição de valores e exclusão.
 */
class BillController extends Controller
{
    public function __construct(
        protected ExpenseService $expenseService,
        protected IncomeService $incomeService
    ) {}

    /**
     * Exibe o painel mensal de Controle de Contas com filtro de escopo do casal,
     * navegação de mês/ano, indicadores de alertas e cards de resumo financeiro.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $activeProfile = Profile::find(session('active_profile_id'));
        if (!$activeProfile) {
            return redirect()->route('profiles.index');
        }

        // Define o mês visualizado a partir da query string ?month=YYYY-MM (padrão: mês atual)
        $monthParam = $request->query('month', now()->format('Y-m'));
        try {
            $currentMonth = Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth();
        } catch (\Exception $e) {
            $currentMonth = now()->startOfMonth();
        }

        // Garante que todas as despesas fixas e variáveis ativas possuam fatura gerada neste mês
        $this->expenseService->ensureRecurringBillsForMonth($currentMonth);

        // Filtro de visualização: 'all' (Todas da Casa), 'mine_and_house' (Minhas + Casa), 'only_mine' (Só Minhas)
        $scope = $request->query('scope', 'all');

        $billsQuery = Bill::with(['expense.profile', 'paidBy'])
            ->whereYear('due_date', $currentMonth->year)
            ->whereMonth('due_date', $currentMonth->month)
            ->whereHas('expense', function ($q) use ($scope, $activeProfile) {
                $q->where('is_simulation', false);

                if ($scope === 'mine_and_house') {
                    $q->where(function ($sub) use ($activeProfile) {
                        $sub->where('profile_id', $activeProfile->id)
                            ->orWhereNull('profile_id');
                    });
                } elseif ($scope === 'only_mine') {
                    $q->where('profile_id', $activeProfile->id);
                }
            })
            ->orderByRaw("CASE WHEN status = 'paid' THEN 1 ELSE 0 END ASC") // Mantém faturas pendentes no topo
            ->orderBy('due_date', 'asc');

        $bills = $billsQuery->get();

        // Totalizadores de despesas (considera 50% nas contas da Casa quando o filtro é 'mine_and_house')
        $totalAmount = round((float) $bills->sum(fn (Bill $b) => $b->getAmountForScope($scope)), 2);
        $paidAmount = round((float) $bills->where('status', 'paid')->sum(fn (Bill $b) => $b->getAmountForScope($scope)), 2);
        $pendingAmount = round((float) $bills->where('status', '!=', 'paid')->sum(fn (Bill $b) => $b->getAmountForScope($scope)), 2);

        // Receitas vigentes no mês para o escopo selecionado e cálculo do Saldo Livre
        $incomes = $this->incomeService->getIncomesForMonth($currentMonth, $scope, $activeProfile->id);
        $totalIncome = round((float) $incomes->sum(fn (Income $inc) => $inc->getAmountForScope($scope)), 2);
        $freeBalance = round((float) ($totalIncome - $totalAmount), 2);

        // Separa faturas que exigem atenção imediata para os indicadores compactos
        $overdueBills = $bills->filter(fn (Bill $b) => $b->is_overdue);
        $dueSoonBills = $bills->filter(fn (Bill $b) => $b->is_due_soon);
        $reviewBills = $bills->where('status', 'needs_review');

        // Define a cor do título do mês seguindo a hierarquia:
        // 1º Vermelho (atrasadas) -> 2º Amarelo (vencendo em breve) -> 3º Branco (padrão)
        $monthTitleColorClass = match (true) {
            $overdueBills->isNotEmpty() => 'text-danger',
            $dueSoonBills->isNotEmpty() => 'text-warning',
            default => 'text-white',
        };

        $profiles = Profile::orderBy('id')->get();

        return view('modules.finance.bills', compact(
            'activeProfile',
            'profiles',
            'currentMonth',
            'scope',
            'bills',
            'totalAmount',
            'paidAmount',
            'pendingAmount',
            'incomes',
            'totalIncome',
            'freeBalance',
            'overdueBills',
            'dueSoonBills',
            'reviewBills',
            'monthTitleColorClass'
        ));
    }

    /**
     * Valida e cria uma nova despesa (fixa, variável ou parcelada).
     * Utiliza a Error Bag 'createExpense' para reabrir o modal correto em caso de falha.
     */
    public function storeExpense(Request $request): RedirectResponse
    {
        // Normaliza vírgula decimal brasileira (ex: "2000,62" -> "2000.62") e zeros à esquerda no dia (ex: "07" -> "7")
        $request->merge([
            'base_amount' => str_replace(',', '.', (string) $request->input('base_amount')),
            'due_day' => ltrim((string) $request->input('due_day'), '0'),
        ]);

        $data = $request->validateWithBag('createExpense', [
            'title' => 'required|string|max:100',
            'profile_id' => 'nullable|exists:profiles,id',
            'category' => 'required|string|max:50',
            'type' => 'required|in:fixed,variable,installment',
            'base_amount' => 'required|numeric|min:0.01',
            'total_installments' => 'required_if:type,installment|nullable|integer|min:2|max:120',
            'due_day' => 'required|integer|min:1|max:31',
            'start_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ], [
            'title.required' => 'Informe a descrição da conta.',
            'base_amount.required' => 'Informe o valor.',
            'base_amount.numeric' => 'Informe um valor numérico válido.',
            'base_amount.min' => 'O valor deve ser maior que zero.',
            'total_installments.required_if' => 'Informe o número de parcelas para compras parceladas.',
            'total_installments.min' => 'O parcelamento deve ter no mínimo 2 parcelas.',
            'due_day.required' => 'Informe o dia do vencimento.',
            'due_day.integer' => 'O dia do vencimento deve ser um número inteiro.',
            'due_day.min' => 'O dia deve ser entre 1 e 31.',
            'due_day.max' => 'O dia deve ser entre 1 e 31.',
        ]);

        $this->expenseService->createExpense($data);

        return back()->with('success', 'Despesa cadastrada com sucesso!');
    }

    /**
     * Alterna o estado de pagamento de uma fatura entre paga ('paid') e pendente ('pending'),
     * registrando qual perfil efetuou a baixa.
     */
    public function togglePay(Bill $bill): RedirectResponse
    {
        $activeProfileId = session('active_profile_id');
        if (!$activeProfileId) {
            return redirect()->route('profiles.index');
        }

        $this->expenseService->toggleBillPayment($bill, $activeProfileId);

        $msg = $bill->status === 'paid' ? 'Conta marcada como paga!' : 'Pagamento desfeito.';

        return back()->with('success', $msg);
    }

    /**
     * Atualiza o valor efetivo de uma fatura (especialmente útil em contas variáveis como Luz/Água).
     * Em caso de erro de validação, grava 'failed_bill_id' na sessão para reabrir o modal da fatura exata.
     */
    public function updateAmount(Request $request, Bill $bill): RedirectResponse
    {
        $request->merge([
            'amount' => str_replace(',', '.', (string) $request->input('amount')),
        ]);

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0',
            'update_base' => 'nullable|boolean',
        ], [
            'amount.required' => 'Informe o valor da fatura.',
            'amount.numeric' => 'Informe um valor numérico válido.',
            'amount.min' => 'O valor não pode ser negativo.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator, 'editBill')
                ->withInput()
                ->with('failed_bill_id', $bill->id);
        }

        $data = $validator->validated();

        $this->expenseService->updateBillAmount(
            $bill,
            (float) $data['amount'],
            (bool) ($data['update_base'] ?? false)
        );

        return back()->with('success', 'Valor da fatura atualizado!');
    }

    /**
     * Remove permanentemente o contrato de despesa e todas as suas faturas vinculadas.
     */
    public function destroyExpense(Expense $expense): RedirectResponse
    {
        $expense->delete();

        return back()->with('success', 'Despesa e suas parcelas foram removidas.');
    }
}