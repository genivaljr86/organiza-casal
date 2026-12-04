<?php

namespace Tests\Feature\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes de integração para o Simulador desacoplado e categorias financeiras.
 *
 * Valida a criação de cenários simulados com categoria selecionada pelo usuário
 * e o lançamento direto como despesa parcelada real via JSON (modal do Planejamento).
 */
class SimulatorDecoupledTest extends TestCase
{
    use RefreshDatabase;

    private Profile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->profile = Profile::create([
            'name' => 'Genival Jr',
            'badge_color' => '#0d6efd',
        ]);
    }

    /**
     * Garante que a migration populou as categorias padrão e que o escopo activeOrdered funciona.
     */
    public function test_loads_seeded_active_categories_in_order(): void
    {
        $categories = Category::activeOrdered()->pluck('name')->all();

        $this->assertContains('Moradia', $categories);
        $this->assertContains('Eletrônicos', $categories);
        $this->assertContains('Geral', $categories);
    }

    /**
     * Valida que uma simulação salva armazena a categoria escolhida em vez de 'Simulação'.
     */
    public function test_stores_simulation_with_selected_category(): void
    {
        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->postJson(route('finance.simulator.store'), [
                'title' => 'Cadeira Ergonômica',
                'category' => 'Eletrônicos',
                'profile_id' => $this->profile->id,
                'base_amount' => '250,00',
                'total_installments' => 6,
                'due_day' => 10,
                'start_date' => now()->addMonth()->startOfMonth()->format('Y-m-d'),
                'launch_as_real' => false,
            ]);

        $response->assertCreated()
            ->assertJsonPath('expense.title', 'Cadeira Ergonômica')
            ->assertJsonPath('expense.category', 'Eletrônicos')
            ->assertJsonPath('expense.is_simulation', true);

        $this->assertDatabaseHas('finance_expenses', [
            'title' => 'Cadeira Ergonômica',
            'category' => 'Eletrônicos',
            'type' => 'installment',
            'is_simulation' => true,
        ]);
    }

    /**
     * Valida que o botão 'Lançar como Conta Real' (usado ao concluir uma tarefa no Planejamento)
     * cria diretamente uma despesa parcelada real (is_simulation = false) com as faturas mensais.
     */
    public function test_launches_simulated_task_directly_as_real_installment_expense(): void
    {
        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->postJson(route('finance.simulator.store'), [
                'title' => 'Envelopamento Cozinha',
                'category' => 'Moradia',
                'profile_id' => null,
                'base_amount' => '400,00',
                'total_installments' => 4,
                'due_day' => 15,
                'start_date' => now()->addMonth()->startOfMonth()->format('Y-m-d'),
                'launch_as_real' => true,
            ]);

        $response->assertCreated()
            ->assertJsonPath('expense.title', 'Envelopamento Cozinha')
            ->assertJsonPath('expense.category', 'Moradia')
            ->assertJsonPath('expense.is_simulation', false);

        $expense = Expense::where('title', 'Envelopamento Cozinha')->firstOrFail();
        $this->assertFalse($expense->is_simulation);
        $this->assertEquals(4, $expense->bills()->count());
    }
}