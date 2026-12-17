<?php

namespace App\Core\Services;

use App\Core\Models\Profile;
use App\Core\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushService
{
    /**
     * Envia uma notificação Web Push para os dispositivos inscritos de um perfil.
     *
     * @param  string  $preference  'any' | 'daily_summary' | 'partner_actions'
     */
    public function sendToProfile(Profile $profile, array $payload, string $preference = 'any'): int
    {
        $publicKey = config('services.webpush.public_key');
        $privateKey = config('services.webpush.private_key');

        if (empty($publicKey) || empty($privateKey)) {
            Log::warning('WebPush ignorado: chaves VAPID não configuradas no .env.');
            return 0;
        }

        $query = PushSubscription::where('profile_id', $profile->id);

        if ($preference === 'daily_summary') {
            $query->where('receive_daily_summary', true);
        } elseif ($preference === 'partner_actions') {
            $query->where('receive_partner_actions', true);
        }

        $subscriptions = $query->get();
        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $auth = [
            'VAPID' => [
                'subject' => config('services.webpush.subject', 'mailto:contato@organizacasal.local'),
                'publicKey' => $publicKey,
                'privateKey' => $privateKey,
            ],
        ];

        $webPush = new WebPush($auth);
        $webPush->setReuseVAPIDHeaders(true);

        $jsonPayload = json_encode([
            'title' => $payload['title'] ?? 'OrganizaCasal',
            'body' => $payload['body'] ?? '',
            'url' => $payload['url'] ?? '/',
            'icon' => $payload['icon'] ?? '/favicon.ico',
            'tag' => $payload['tag'] ?? 'organizacasal-default',
        ]);

        foreach ($subscriptions as $sub) {
            $subscription = Subscription::create([
                'endpoint' => $sub->endpoint,
                'publicKey' => $sub->public_key,
                'authToken' => $sub->auth_token,
                'contentEncoding' => $sub->content_encoding ?: 'aes128gcm',
            ]);

            $webPush->queueNotification($subscription, $jsonPayload);
        }

        $sentCount = 0;

        foreach ($webPush->flush() as $report) {
            $endpoint = $report->getRequest()->getUri()->__toString();

            if ($report->isSuccess()) {
                $sentCount++;
                continue;
            }

            $statusCode = $report->getResponse()?->getStatusCode();

            // Remove inscrições revogadas/expiradas pelo navegador
            if (in_array($statusCode, [404, 410], true) || $report->isSubscriptionExpired()) {
                PushSubscription::where('endpoint', $endpoint)->delete();
            } else {
                Log::warning('Falha ao enviar WebPush', [
                    'endpoint' => $endpoint,
                    'reason' => $report->getReason(),
                    'status' => $statusCode,
                ]);
            }
        }

        return $sentCount;
    }
}