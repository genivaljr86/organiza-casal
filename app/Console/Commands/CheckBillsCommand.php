<?php

namespace App\Console\Commands;

use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Services\ExpenseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Comando Artisan executado diariamente (via Scheduler ou manualmente)
 * para garantir a geração antecipada das faturas recorrentes do mês atual e seguinte,
 * diagnosticar pendências financeiras e notificar serviços externos (ex: n8n) via Webhook.
 */
class CheckBillsCommand extends Command
{
    /**
     * Assinatura do comando para execução via CLI ou Scheduler.
     * A flag opcional --notify habilita o disparo do payload JSON para o Webhook configurado.
     *
     * @var string
     */
    protected $signature = 'finance:check-bills {--notify : Envia o resumo para o Webhook configurado}';

    /**
     * Descrição exibida na listagem de comandos do Artisan.
     *
     * @var string
     */
    protected $description = 'Gera faturas recorrentes e verifica vencimentos próximos, atrasos e contas variáveis pendentes.';

    /**
     * Executa a rotina diária de verificação de contas:
     * 1. Gera faturas recorrentes (fixas/variáveis) do mês atual e do próximo mês;
     * 2. Filtra faturas atrasadas, vencendo em até 3 dias e variáveis aguardando confirmação;
     * 3. Exibe tabela de resumo no terminal e dispara o Webhook caso --notify esteja ativo.
     *
     * @param ExpenseService $expenseService Serviço de gerenciamento de despesas e faturas
     * @return int Código de saída do comando (Command::SUCCESS)
     */
    public function handle(ExpenseService $expenseService): int
    {
        $this->info('Iniciando rotina diária do OrganizaCasal...');

        // 1. Garante faturas do mês atual e do próximo mês
        $expenseService->ensureRecurringBillsForMonth(now());
        $expenseService->ensureRecurringBillsForMonth(now()->addMonth());

        // 2. Busca contas não pagas (excluindo simulações)
        $unpaidBills = Bill::with('expense.profile')
            ->where('status', '!=', 'paid')
            ->whereHas('expense', fn ($q) => $q->where('is_simulation', false))
            ->orderBy('due_date', 'asc')
            ->get();

        

        $overdue = $unpaidBills->filter(fn (Bill $b) => $b->is_overdue);
        $dueSoon = $unpaidBills->filter(fn (Bill $b) => $b->is_due_soon);
        $needsReview = $unpaidBills->where('status', 'needs_review')
            ->filter(fn (Bill $b) => $b->due_date->isCurrentMonth());

        $calendarService = app(\App\Core\Services\GoogleCalendarService::class);
        if ($calendarService->isConfigured()) {
            $syncedCount = 0;
            foreach ($unpaidBills->whereNull('google_event_id') as $billToSync) {
                $calendarService->syncBill($billToSync);
                $syncedCount++;
            }
            if ($syncedCount > 0) {
                $this->info("Sincronizadas {$syncedCount} fatura(s) pendente(s) com o Google Agenda.");
            }

            if ($calendarService->syncOverdueSummary($overdue)) {
                $this->info('Alerta diário de contas atrasadas criado/atualizado no Google Agenda.');
            }
        }

        // Exibe resumo limpo no terminal
        $this->table(
            ['Categoria', 'Quantidade', 'Contas'],
            [
                ['Atrasadas', $overdue->count(), $overdue->pluck('expense.title')->join(', ') ?: '-'],
                ['Vencendo em até 3 dias', $dueSoon->count(), $dueSoon->pluck('expense.title')->join(', ') ?: '-'],
                ['Variáveis aguardando valor', $needsReview->count(), $needsReview->pluck('expense.title')->join(', ') ?: '-'],
            ]
        );

        // 3. Atualiza o sistema de notificações
        app(\App\Core\Services\NotificationCenterService::class)->syncFinanceNotifications();

        // 3. Dispara Webhook (ex: n8n / Telegram) se houver algo relevante e a flag --notify estiver ativa
        $hasAlerts = $overdue->isNotEmpty() || $dueSoon->isNotEmpty() || $needsReview->isNotEmpty();
        $webhookUrl = config('services.finance_webhook.url');

        if ($this->option('notify') && $hasAlerts && $webhookUrl) {
            $payload = [
                'date' => now()->format('d/m/Y'),
                'summary' => [
                    'overdue_count' => $overdue->count(),
                    'due_soon_count' => $dueSoon->count(),
                    'needs_review_count' => $needsReview->count(),
                ],
                'overdue' => $overdue->map(fn (Bill $b) => [
                    'title' => $b->expense->title,
                    'owner' => $b->expense->owner_name,
                    'due_date' => $b->due_date->format('d/m/Y'),
                    'amount' => (float) $b->amount,
                ])->values(),
                'due_soon' => $dueSoon->map(fn (Bill $b) => [
                    'title' => $b->expense->title,
                    'owner' => $b->expense->owner_name,
                    'due_date' => $b->due_date->format('d/m/Y'),
                    'amount' => (float) $b->amount,
                ])->values(),
                'needs_review' => $needsReview->map(fn (Bill $b) => [
                    'title' => $b->expense->title,
                    'owner' => $b->expense->owner_name,
                    'due_date' => $b->due_date->format('d/m/Y'),
                    'estimated_amount' => (float) $b->amount,
                ])->values(),
            ];

            try {
                Http::timeout(10)->post($webhookUrl, $payload);
                $this->info('Webhook de alerta enviado com sucesso!');
            } catch (\Throwable $e) {
                Log::error('Falha ao enviar webhook financeiro: ' . $e->getMessage());
                $this->error('Falha ao disparar o Webhook: ' . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}