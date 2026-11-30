<?php

namespace Tests\Feature\Console;

use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Testes de integração (Feature) do comando diário finance:check-bills.
 * Valida a geração antecipada de faturas recorrentes para o mês atual e seguinte
 * e o disparo estruturado do payload JSON via Webhook quando --notify está ativo.
 */
class CheckBillsCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Garante que o comando gera faturas recorrentes para o mês atual e próximo mês
     * e envia o resumo de pendências para o Webhook configurado quando --notify é passado.
     */
    public function test_generates_recurring_bills_and_dispatches_webhook_alerts(): void
    {
        // Define a URL do webhook antes de inicializar o fake HTTP
        config(['services.finance_webhook.url' => 'https://n8n.exemplo.local/webhook/financas']);

        // Intercepta todas as requisições HTTP externas
        Http::fake();

        // Despesa fixa ativa iniciada no mês seguinte (não gera atraso no mês atual,
        // mas garante a geração antecipada da fatura do próximo mês pelo comando)
        $fixedExpense = Expense::create([
            'profile_id' => null,
            'title' => 'Condomínio',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 550.00,
            'due_day' => 10,
            'start_date' => now()->addMonth()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        // Despesa com fatura vencida ontem para acionar exatamente 1 alerta de atraso
        $overdueExpense = Expense::create([
            'profile_id' => null,
            'title' => 'Internet Fibra',
            'category' => 'Serviços',
            'type' => 'fixed',
            'base_amount' => 119.90,
            'due_day' => 5,
            'start_date' => now()->subMonth()->startOfMonth(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        Bill::create([
            'expense_id' => $overdueExpense->id,
            'due_date' => today()->subDay(),
            'amount' => 119.90,
            'status' => 'pending',
        ]);

        // Executa o comando Artisan com a flag de notificação
        $this->artisan('finance:check-bills --notify')
            ->expectsOutputToContain('Webhook de alerta enviado com sucesso!')
            ->assertExitCode(0);

        // Confirma geração antecipada da fatura do próximo mês para o Condomínio
        $this->assertEquals(1, $fixedExpense->bills()->count());

        // Confirma que exatamente 1 requisição POST foi disparada para o Webhook
        Http::assertSentCount(1);

        [$recordedRequest] = Http::recorded()[0];
        $payload = $recordedRequest->data();

        $this->assertEquals('POST', $recordedRequest->method());
        $this->assertEquals('https://n8n.exemplo.local/webhook/financas', $recordedRequest->url());
        $this->assertEquals(1, $payload['summary']['overdue_count']);
        $this->assertEquals('Internet Fibra', $payload['overdue'][0]['title']);
    }
}