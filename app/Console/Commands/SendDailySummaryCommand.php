<?php

namespace App\Console\Commands;

use App\Core\Models\Profile;
use App\Core\Services\NotificationCenterService;
use App\Core\Services\WebPushService;
use App\Modules\Finance\Models\Bill;
use App\Modules\Planning\Models\Task;
use Illuminate\Console\Command;

class SendDailySummaryCommand extends Command
{
    protected $signature = 'notifications:send-daily-summary {--force : Envia mesmo se não houver pendências}';
    protected $description = 'Envia o resumo diário via Web Push para todos os perfis inscritos.';

    public function handle(
        NotificationCenterService $notificationService,
        WebPushService $webPushService
    ): int {
        $notificationService->syncFinanceNotifications();

        $profiles = Profile::all();
        $today = today();
        $totalSent = 0;

        foreach ($profiles as $profile) {
            $unpaidBills = Bill::with('expense')
                ->where('status', '!=', 'paid')
                ->whereHas('expense', fn ($q) => $q
                    ->where('is_simulation', false)
                    ->where('is_active', true)
                    ->where(fn ($sub) => $sub->whereNull('profile_id')->orWhere('profile_id', $profile->id))
                )
                ->get();

            $dueTodayCount = $unpaidBills->filter(fn (Bill $b) => $b->due_date->isToday())->count();
            $overdueCount = $unpaidBills->filter(fn (Bill $b) => $b->due_date->lt($today))->count();

            $tasksDueCount = Task::where('status', '!=', 'completed')
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<=', $today)
                ->where(fn ($q) => $q->whereNull('profile_id')->orWhere('profile_id', $profile->id))
                ->count();

            $parts = [];
            if ($dueTodayCount > 0) {
                $parts[] = "{$dueTodayCount} conta(s) vencendo hoje";
            }
            if ($overdueCount > 0) {
                $parts[] = "{$overdueCount} atrasada(s)";
            }
            if ($tasksDueCount > 0) {
                $parts[] = "{$tasksDueCount} tarefa(s) pendente(s)";
            }

            if (empty($parts) && !$this->option('force')) {
                continue;
            }

            $body = empty($parts)
                ? 'Tudo em dia por aqui! Nenhuma conta ou tarefa vencendo hoje.'
                : implode(' • ', $parts);

            $sent = $webPushService->sendToProfile($profile, [
                'title' => "Resumo Diário — {$profile->name}",
                'body' => $body,
                'url' => route('finance.bills.index', [], false),
                'tag' => 'daily-summary-' . $today->toDateString(),
            ], 'daily_summary');

            $totalSent += $sent;
        }

        $this->info("Resumo diário processado. Notificações enviadas: {$totalSent}");

        return self::SUCCESS;
    }
}