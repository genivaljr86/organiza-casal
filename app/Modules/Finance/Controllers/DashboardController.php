<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Models\Profile;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Services\ExpenseService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        protected ExpenseService $expenseService
    ) {}

    public function index(Request $request)
    {
        $activeProfile = Profile::find(session('active_profile_id'));
        if (!$activeProfile) {
            return redirect()->route('profiles.index');
        }

        // Define o mês visualizado (padrão: mês atual)
        $monthParam = $request->query('month', now()->format('Y-m'));
        try {
            $currentMonth = Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth();
        } catch (\Exception $e) {
            $currentMonth = now()->startOfMonth();
        }

        // Garante que contas fixas e variáveis ativas existam nesse mês
        $this->expenseService->ensureRecurringBillsForMonth($currentMonth);

        // Filtro de escopo: 'all' (padrão), 'mine_and_house', 'only_mine'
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
            ->orderByRaw("CASE WHEN status = 'paid' THEN 1 ELSE 0 END ASC") // Pendentes primeiro
            ->orderBy('due_date', 'asc');

        $bills = $billsQuery->get();

        // Totais dos cards (considerando 50% para contas da Casa quando o filtro for 'mine_and_house')
        $totalAmount = $bills->sum(fn ($b) => $b->getAmountForScope($scope));
        $paidAmount = $bills->where('status', 'paid')->sum(fn ($b) => $b->getAmountForScope($scope));
        $pendingAmount = $bills->where('status', '!=', 'paid')->sum(fn ($b) => $b->getAmountForScope($scope));

        // Alertas críticos do mês
        $overdueBills = $bills->filter(fn ($b) => $b->is_overdue);
        $dueSoonBills = $bills->filter(fn ($b) => $b->is_due_soon);
        $reviewBills = $bills->where('status', 'needs_review');

        $profiles = Profile::orderBy('id')->get();

        return view('modules.finance.dashboard', compact(
            'activeProfile',
            'profiles',
            'currentMonth',
            'scope',
            'bills',
            'totalAmount',
            'paidAmount',
            'pendingAmount',
            'overdueBills',
            'dueSoonBills',
            'reviewBills'
        ));
    }

    public function storeExpense(Request $request)
    {
        // Normaliza vírgula para ponto no valor e remove zeros à esquerda no dia (ex: "07" -> "7")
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

    public function togglePay(Bill $bill)
    {
        $activeProfileId = session('active_profile_id');
        if (!$activeProfileId) {
            return redirect()->route('profiles.index');
        }

        $this->expenseService->toggleBillPayment($bill, $activeProfileId);

        $msg = $bill->status === 'paid' ? 'Conta marcada como paga!' : 'Pagamento desfeito.';
        return back()->with('success', $msg);
    }

    public function updateAmount(Request $request, Bill $bill)
    {
        $request->merge([
            'amount' => str_replace(',', '.', (string) $request->input('amount')),
        ]);

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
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

    public function destroyExpense(Expense $expense)
    {
        $expense->delete();
        return back()->with('success', 'Despesa e suas parcelas foram removidas.');
    }
}