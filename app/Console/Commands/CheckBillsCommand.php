<?php

namespace App\Console\Commands;

use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Services\ExpenseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CheckBillsCommand extends Command
{
    /**
     * Assinatura do comando para rodar no terminal ou no Scheduler.
     */
    protected $signature = 'finance:check-bills {--notify : Envia o resumo para o Webhook configurado}';

    protected $description = 'Gera faturas recorrentes e verifica vencimentos próximos, atrasos e contas variáveis pendentes.';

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

        $overdue = $unpaidBills->filter(fn ($b) => $b->is_overdue);
        $dueSoon = $unpaidBills->filter(fn ($b) => $b->is_due_soon);
        $needsReview = $unpaidBills->where('status', 'needs_review')
            ->filter(fn ($b) => $b->due_date->isCurrentMonth());

        // Exibe resumo limpo no terminal
        $this->table(
            ['Categoria', 'Quantidade', 'Contas'],
            [
                ['Atrasadas', $overdue->count(), $overdue->pluck('expense.title')->join(', ') ?: '-'],
                ['Vencendo em até 3 dias', $dueSoon->count(), $dueSoon->pluck('expense.title')->join(', ') ?: '-'],
                ['Variáveis aguardando valor', $needsReview->count(), $needsReview->pluck('expense.title')->join(', ') ?: '-'],
            ]
        );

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
                'overdue' => $overdue->map(fn ($b) => [
                    'title' => $b->expense->title,
                    'owner' => $b->expense->owner_name,
                    'due_date' => $b->due_date->format('d/m/Y'),
                    'amount' => (float) $b->amount,
                ])->values(),
                'due_soon' => $dueSoon->map(fn ($b) => [
                    'title' => $b->expense->title,
                    'owner' => $b->expense->owner_name,
                    'due_date' => $b->due_date->format('d/m/Y'),
                    'amount' => (float) $b->amount,
                ])->values(),
                'needs_review' => $needsReview->map(fn ($b) => [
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