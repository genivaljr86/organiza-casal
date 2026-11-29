<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Models\Profile;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Services\ExpenseService;
use App\Modules\Finance\Services\ForecastService;
use Illuminate\Http\Request;

class SimulatorController extends Controller
{
    public function __construct(
        protected ForecastService $forecastService,
        protected ExpenseService $expenseService
    ) {}

    public function index(Request $request)
    {
        $activeProfile = Profile::find(session('active_profile_id'));
        if (!$activeProfile) {
            return redirect()->route('profiles.index');
        }

        $projections = [
            'all' => $this->forecastService->getMonthlyProjection(12, null),
            'mine_and_house' => $this->forecastService->getMonthlyProjection(12, $activeProfile->id),
        ];

        $savedSimulations = Expense::with('profile')
            ->where('is_simulation', true)
            ->orderBy('created_at', 'desc')
            ->get();

        $profiles = Profile::orderBy('id')->get();

        return view('modules.finance.simulator', compact(
            'activeProfile',
            'profiles',
            'projections',
            'savedSimulations'
        ));
    }

    public function store(Request $request)
    {
        $request->merge([
            'base_amount' => str_replace(',', '.', (string) $request->input('base_amount')),
            'due_day' => ltrim((string) $request->input('due_day', '10'), '0'),
        ]);

        $data = $request->validateWithBag('createSimulation', [
            'title' => 'required|string|max:100',
            'profile_id' => 'nullable|exists:profiles,id',
            'category' => 'required|string|max:50',
            'base_amount' => 'required|numeric|min:0.01',
            'total_installments' => 'required|integer|min:1|max:120',
            'due_day' => 'required|integer|min:1|max:31',
            'start_date' => 'required|date',
        ], [
            'title.required' => 'Dê um nome para a simulação.',
            'base_amount.required' => 'Informe o valor da parcela.',
            'base_amount.numeric' => 'Informe um valor numérico válido.',
            'base_amount.min' => 'O valor deve ser maior que zero.',
            'total_installments.required' => 'Informe o número de parcelas.',
        ]);

        $data['type'] = $data['total_installments'] > 1 ? 'installment' : 'fixed';
        $data['is_simulation'] = true;

        $this->expenseService->createExpense($data);

        return back()->with('success', 'Cenário salvo na simulação!');
    }

    public function promote(Expense $expense)
    {
        if (!$expense->is_simulation) {
            return back();
        }

        $this->forecastService->promoteSimulationToReal($expense);

        return redirect()
            ->route('finance.dashboard')
            ->with('success', "'{$expense->title}' foi efetivada e já consta nas contas reais!");
    }

    public function destroy(Expense $expense)
    {
        if ($expense->is_simulation) {
            $expense->delete();
        }

        return back()->with('success', 'Cenário simulado removido.');
    }
}