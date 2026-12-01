<?php

namespace App\Modules\Finance\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Income;
use App\Modules\Finance\Services\IncomeService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Controlador responsável pelo gerenciamento das receitas do casal:
 * cadastro de salários fixos ou ganhos esporádicos (one_off),
 * reajuste salarial a partir de um mês específico e encerramento/exclusão.
 */
class IncomeController extends Controller
{
    public function __construct(
        protected IncomeService $incomeService
    ) {}

    /**
     * Valida e cadastra uma nova receita (fixa recorrente ou esporádica avulsa).
     * Utiliza a Error Bag 'createIncome' para reabrir o modal correto em caso de falha.
     */
    public function store(Request $request): RedirectResponse
    {
        // Normaliza vírgula decimal brasileira e zeros à esquerda no dia de recebimento
        $request->merge([
            'amount' => str_replace(',', '.', (string) $request->input('amount')),
            'receipt_day' => ltrim((string) $request->input('receipt_day', '5'), '0'),
        ]);

        $data = $request->validateWithBag('createIncome', [
            'title' => 'required|string|max:100',
            'profile_id' => 'nullable|exists:profiles,id',
            'type' => 'required|in:fixed,one_off',
            'amount' => 'required|numeric|min:0.01',
            'receipt_day' => 'required|integer|min:1|max:31',
            'start_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ], [
            'title.required' => 'Informe a descrição da receita (ex: Salário, Freela).',
            'amount.required' => 'Informe o valor líquido.',
            'amount.numeric' => 'Informe um valor numérico válido.',
            'amount.min' => 'O valor deve ser maior que zero.',
            'receipt_day.required' => 'Informe o dia previsto de recebimento.',
            'receipt_day.min' => 'O dia deve ser entre 1 e 31.',
            'receipt_day.max' => 'O dia deve ser entre 1 e 31.',
        ]);

        $this->incomeService->createIncome($data);

        return back()->with('success', 'Receita cadastrada com sucesso!');
    }

    /**
     * Reajusta o valor de uma receita fixa a partir do mês visualizado,
     * preservando automaticamente o valor antigo nos meses anteriores.
     */
    public function adjust(Request $request, Income $income): RedirectResponse
    {
        $request->merge([
            'amount' => str_replace(',', '.', (string) $request->input('amount')),
        ]);

        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01',
            'effective_month' => 'required|date_format:Y-m',
        ], [
            'amount.required' => 'Informe o novo valor da receita.',
            'amount.numeric' => 'Informe um valor numérico válido.',
            'amount.min' => 'O valor deve ser maior que zero.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator, 'adjustIncome')
                ->withInput()
                ->with('failed_income_id', $income->id);
        }

        $data = $validator->validated();
        $effectiveMonth = Carbon::createFromFormat('Y-m', $data['effective_month'])->startOfMonth();

        $this->incomeService->adjustFixedIncome(
            $income,
            (float) $data['amount'],
            $effectiveMonth
        );

        return back()->with('success', 'Valor da receita atualizado a partir de ' . $effectiveMonth->translatedFormat('M/Y') . '!');
    }

    /**
     * Encerra uma receita fixa a partir do mês informado ou remove uma entrada avulsa.
     */
    public function destroy(Request $request, Income $income): RedirectResponse
    {
        $stopMonthParam = $request->input('stop_month', now()->format('Y-m'));

        try {
            $stopMonth = Carbon::createFromFormat('Y-m', $stopMonthParam)->startOfMonth();
        } catch (\Exception $e) {
            $stopMonth = now()->startOfMonth();
        }

        $this->incomeService->stopIncomeFromMonth($income, $stopMonth);

        return back()->with('success', 'Receita encerrada/removida com sucesso.');
    }
}