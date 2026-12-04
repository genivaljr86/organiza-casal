<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Models\Profile;
use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Services\ExpenseService;
use App\Modules\Finance\Services\ForecastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Controlador responsável pelo Simulador de Impacto Futuro.
 * Permite projetar o orçamento dos próximos 12 meses, salvar cenários rascunho
 * ou lançar diretamente uma compra simulada como despesa real do casal.
 */
class SimulatorController extends Controller
{
    public function __construct(
        protected ForecastService $forecastService,
        protected ExpenseService $expenseService
    ) {}

    /**
     * Exibe a tela dedicada do simulador carregando projeções de 12 meses,
     * categorias financeiras ativas e cenários salvos.
     */
    public function index(Request $request): View|RedirectResponse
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
        $categories = Category::activeOrdered()->get();

        return view('modules.finance.simulator', compact(
            'activeProfile',
            'profiles',
            'categories',
            'projections',
            'savedSimulations'
        ));
    }

    /**
     * Salva um cenário simulado (is_simulation = true) ou já efetiva diretamente
     * como conta real (quando 'launch_as_real' é enviado pelo modal/formulário).
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        // Normaliza vírgula decimal brasileira e zeros à esquerda no dia de vencimento
        $request->merge([
            'base_amount' => str_replace(',', '.', (string) $request->input('base_amount')),
            'due_day' => ltrim((string) $request->input('due_day', '10'), '0') ?: '10',
        ]);

        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:100',
            'profile_id' => 'nullable|exists:profiles,id',
            'category' => 'required|string|max:50',
            'base_amount' => 'required|numeric|min:0.01',
            'total_installments' => 'required|integer|min:1|max:120',
            'due_day' => 'required|integer|min:1|max:31',
            'start_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'launch_as_real' => 'nullable|boolean',
        ], [
            'title.required' => 'Dê um nome para a compra ou simulação.',
            'category.required' => 'Selecione uma categoria.',
            'base_amount.required' => 'Informe o valor da parcela.',
            'base_amount.numeric' => 'Informe um valor numérico válido.',
            'base_amount.min' => 'O valor deve ser maior que zero.',
            'total_installments.required' => 'Informe o número de parcelas.',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors(),
                ], 422);
            }

            return back()->withErrors($validator, 'createSimulation')->withInput();
        }

        $data = $validator->validated();
        $launchAsReal = (bool) ($data['launch_as_real'] ?? false);
        unset($data['launch_as_real']);

        $data['type'] = $data['total_installments'] > 1 ? 'installment' : 'fixed';
        $data['is_simulation'] = !$launchAsReal;

        $expense = $this->expenseService->createExpense($data);

        $message = $launchAsReal
            ? "'{$expense->title}' foi lançada nas contas reais ({$expense->category})!"
            : "Cenário '{$expense->title}' salvo na simulação!";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'expense' => [
                    'id' => $expense->id,
                    'title' => $expense->title,
                    'category' => $expense->category,
                    'is_simulation' => $expense->is_simulation,
                ],
            ], 201);
        }

        return back()->with('success', $message);
    }

    /**
     * Efetiva um cenário simulado, convertendo-o em uma despesa real.
     */
    public function promote(Expense $expense): RedirectResponse
    {
        if (!$expense->is_simulation) {
            return back();
        }

        $this->forecastService->promoteSimulationToReal($expense);

        return redirect()
            ->route('finance.bills.index')
            ->with('success', "'{$expense->title}' foi efetivada e já consta nas contas reais!");
    }

    /**
     * Descarta um cenário simulado rascunho e suas respectivas parcelas.
     */
    public function destroy(Expense $expense): RedirectResponse
    {
        if ($expense->is_simulation) {
            $expense->delete();
        }

        return back()->with('success', 'Cenário simulado removido.');
    }
}