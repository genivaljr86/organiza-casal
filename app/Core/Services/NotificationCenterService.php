<?php

namespace App\Core\Services;

use App\Core\Models\Profile;
use App\Core\Models\ProfileNotification;
use App\Modules\Finance\Models\Bill;
use Illuminate\Support\Collection;

class NotificationCenterService
{

    public function __construct(protected WebPushService $webPushService) {}
    /**
     * Sincroniza as notificações financeiras (atrasadas, vencendo em até 3 dias
     * e variáveis aguardando confirmação) para todos os perfis cadastrados.
     */
    public function syncFinanceNotifications(): void
    {
        $profiles = Profile::all();
        if ($profiles->isEmpty()) {
            return;
        }

        $unpaidBills = Bill::with('expense')
            ->where('status', '!=', 'paid')
            ->whereHas('expense', fn ($q) => $q->where('is_simulation', false)->where('is_active', true))
            ->get();

        foreach ($profiles as $profile) {
            $activeKeys = [];

            // Filtra apenas faturas da Casa (profile_id null) ou do próprio perfil
            $relevantBills = $unpaidBills->filter(
                fn (Bill $b) => is_null($b->expense->profile_id) || (int) $b->expense->profile_id === (int) $profile->id
            );

            foreach ($relevantBills as $bill) {
                $amountFormatted = 'R$ ' . number_format((float) $bill->amount, 2, ',', '.');
                $parcel = $bill->installment_label ? " ({$bill->installment_label})" : '';
                $titleWithParcel = "{$bill->expense->title}{$parcel}";
                $actionUrl = route('finance.bills.index', [
                    'month' => $bill->due_date->format('Y-m'),
                    'bill' => $bill->id,
                ], false);

                if ($bill->is_overdue) {
                    $days = (int) $bill->due_date->startOfDay()->diffInDays(now()->startOfDay());
                    $key = "bill_overdue_{$bill->id}";
                    $activeKeys[] = $key;

                    $this->upsertNotification($profile, $key, [
                        'channel_source' => 'finance',
                        'type' => 'overdue',
                        'title' => "Conta atrasada: {$titleWithParcel}",
                        'body' => "{$amountFormatted} • Venceu em {$bill->due_date->format('d/m')} ({$days}d atraso)",
                        'action_url' => $actionUrl,
                        'payload' => ['bill_id' => $bill->id, 'amount' => (float) $bill->amount],
                    ]);
                } elseif ($bill->is_due_soon) {
                    $when = $bill->due_date->isToday()
                        ? 'vence hoje'
                        : ($bill->due_date->isTomorrow() ? 'vence amanhã' : 'vence em ' . $bill->due_date->format('d/m'));
                    $key = "bill_due_soon_{$bill->id}";
                    $activeKeys[] = $key;

                    $this->upsertNotification($profile, $key, [
                        'channel_source' => 'finance',
                        'type' => 'due_soon',
                        'title' => "Vencimento próximo: {$titleWithParcel}",
                        'body' => "{$amountFormatted} • {$when}",
                        'action_url' => $actionUrl,
                        'payload' => ['bill_id' => $bill->id, 'amount' => (float) $bill->amount],
                    ]);
                }
            }

            // Remove notificações financeiras antigas cujas faturas já foram pagas ou excluídas
            ProfileNotification::where('profile_id', $profile->id)
                ->where('channel_source', 'finance')
                ->when(!empty($activeKeys), fn ($q) => $q->whereNotIn('dedupe_key', $activeKeys))
                ->when(empty($activeKeys), fn ($q) => $q)
                ->delete();
        }
    }

    /**
     * Cria a notificação se ainda não existir (disparando canais externos futuros como WebPush)
     * ou atualiza título/descrição sem resetar seen_at/read_at.
     */
    protected function upsertNotification(Profile $profile, string $dedupeKey, array $attributes): ProfileNotification
    {
        $notification = ProfileNotification::firstOrNew([
            'profile_id' => $profile->id,
            'dedupe_key' => $dedupeKey,
        ]);

        $isNew = !$notification->exists;
        $notification->fill($attributes);
        $notification->save();

        if ($isNew) {
            // Ponto único de extensão para WebPush / Telegram / E-mail no futuro
            $this->dispatchExternalChannels($profile, $notification);
        }

        return $notification;
    }

    /**
     * Notifica o(s) outro(s) perfil(is) sobre uma ação em tempo real do parceiro.
     */
    public function notifyPartner(
        int $actorProfileId,
        string $channelSource,
        string $type,
        string $title,
        string $body,
        string $actionUrl,
        array $payload = []
    ): void {
        $partners = Profile::where('id', '!=', $actorProfileId)->get();

        foreach ($partners as $partner) {
            $dedupeKey = "partner_{$type}_" . md5($actionUrl . '|' . $title . '|' . now()->format('Y-m-d H:i:s'));

            $this->upsertNotification($partner, $dedupeKey, [
                'channel_source' => $channelSource,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'action_url' => $actionUrl,
                'payload' => array_merge($payload, ['preference' => 'partner_actions']),
            ]);
        }
    }

    protected function dispatchExternalChannels(Profile $profile, ProfileNotification $notification): void
    {
        $preference = $notification->payload['preference'] ?? 'any';

        // Evita disparar push em massa durante o syncFinanceNotifications() comum
        if ($notification->channel_source === 'finance' && in_array($notification->type, ['overdue', 'due_soon'], true)) {
            return;
        }

        $this->webPushService->sendToProfile($profile, [
            'title' => $notification->title,
            'body' => $notification->body,
            'url' => $notification->action_url,
            'tag' => $notification->dedupe_key,
        ], $preference);
    }

    /**
     * Retorna o estado atual do centro de notificações para um perfil.
     *
     * @return array{unseen_count: int, items: Collection<int, ProfileNotification>}
     */
    public function getFeedForProfile(int $profileId, int $limit = 20): array
    {
        $items = ProfileNotification::where('profile_id', $profileId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $unseenCount = ProfileNotification::where('profile_id', $profileId)
            ->whereNull('seen_at')
            ->count();

        return [
            'unseen_count' => $unseenCount,
            'items' => $items,
        ];
    }

    /**
     * Marca todas as notificações do perfil como "vistas" (apaga a bolinha vermelha ao abrir o menu).
     */
    public function markAllAsSeen(int $profileId): void
    {
        ProfileNotification::where('profile_id', $profileId)
            ->whereNull('seen_at')
            ->update(['seen_at' => now()]);
    }

    /**
     * Marca uma notificação específica como lida ao ser clicada.
     */
    public function markAsRead(ProfileNotification $notification): void
    {
        $now = now();
        $notification->forceFill([
            'seen_at' => $notification->seen_at ?? $now,
            'read_at' => $notification->read_at ?? $now,
        ])->save();
    }
}