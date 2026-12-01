<?php

namespace Tests\Unit\Finance;

use App\Core\Models\Profile;
use App\Modules\Finance\Services\IncomeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testes unitários do serviço IncomeService.
 * Valida a vigência temporal de receitas fixas, soma de entradas esporádicas (one_off),
 * filtragem por escopo do casal e reajustes salariais sem distorcer meses passados.
 */
class IncomeServiceTest extends TestCase
{
    use RefreshDatabase;

    private IncomeService $service;

    /**
     * Instancia o serviço de receitas antes de cada teste.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new IncomeService();
    }

    /**
     * Garante que salários fixos aparecem em todos os meses seguintes, enquanto receitas
     * esporádicas (one_off, como 13º ou freelas) somam apenas no mês específico.
     */
    public function test_calculates_fixed_and_one_off_incomes_by_month_and_scope(): void
    {
        $genival = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        $julia = Profile::create(['name' => 'Júlia', 'badge_color' => '#0d6efd']);

        // Salário fixo de Genival a partir de Dezembro/2026
        $this->service->createIncome([
            'profile_id' => $genival->id,
            'title' => 'Salário UFSC',
            'type' => 'fixed',
            'amount' => 4500.00,
            'receipt_day' => 2,
            'start_date' => '2026-12-01',
        ]);

        // Salário fixo de Júlia a partir de Dezembro/2026
        $this->service->createIncome([
            'profile_id' => $julia->id,
            'title' => 'Salário Júlia',
            'type' => 'fixed',
            'amount' => 3500.00,
            'receipt_day' => 5,
            'start_date' => '2026-12-01',
        ]);

        // Entrada esporádica (13º / Freela) de Genival apenas em Dezembro/2026
        $this->service->createIncome([
            'profile_id' => $genival->id,
            'title' => 'Freela Laravel',
            'type' => 'one_off',
            'amount' => 1200.00,
            'receipt_day' => 15,
            'start_date' => '2026-12-01',
        ]);

        $december = Carbon::create(2026, 12, 1);
        $january = Carbon::create(2027, 1, 1);

        // Em Dezembro/2026: Genival tem 4500 + 1200 = 5700; Casa toda tem 5700 + 3500 = 9200
        $this->assertEquals(5700.00, $this->service->getTotalIncomeForMonth($december, 'mine_and_house', $genival->id));
        $this->assertEquals(9200.00, $this->service->getTotalIncomeForMonth($december, 'all'));

        // Em Janeiro/2027: o freela avulso não repete; ficam apenas os salários fixos
        $this->assertEquals(4500.00, $this->service->getTotalIncomeForMonth($january, 'mine_and_house', $genival->id));
        $this->assertEquals(8000.00, $this->service->getTotalIncomeForMonth($january, 'all'));
    }

    /**
     * Valida que o reajuste de um salário fixo encerra o registro antigo no mês anterior
     * e cria o novo valor a partir do mês efetivo, mantendo o passado intacto.
     */
    public function test_adjusts_fixed_income_preserving_past_history(): void
    {
        $genival = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);

        $originalSalary = $this->service->createIncome([
            'profile_id' => $genival->id,
            'title' => 'Salário UFSC',
            'type' => 'fixed',
            'amount' => 4500.00,
            'receipt_day' => 2,
            'start_date' => '2026-12-01',
        ]);

        // Reajusta o salário para R$ 5.100,00 a partir de Março/2027
        $this->service->adjustFixedIncome($originalSalary, 5100.00, Carbon::create(2027, 3, 1));

        // Fevereiro/2027 deve preservar o valor antigo (R$ 4.500,00)
        $this->assertEquals(4500.00, $this->service->getTotalIncomeForMonth(Carbon::create(2027, 2, 1), 'only_mine', $genival->id));

        // Março/2027 e Abril/2027 devem refletir o novo salário (R$ 5.100,00)
        $this->assertEquals(5100.00, $this->service->getTotalIncomeForMonth(Carbon::create(2027, 3, 1), 'only_mine', $genival->id));
        $this->assertEquals(5100.00, $this->service->getTotalIncomeForMonth(Carbon::create(2027, 4, 1), 'only_mine', $genival->id));
    }
}