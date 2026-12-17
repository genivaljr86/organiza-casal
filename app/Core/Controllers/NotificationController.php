<?php

namespace App\Core\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\Controller;
use App\Core\Models\ProfileNotification;
use App\Core\Models\Profile;
use App\Core\Models\PushSubscription;
use App\Core\Services\NotificationCenterService;
use App\Core\Services\WebPushService;

class NotificationController extends Controller
{
    public function __construct(protected NotificationCenterService $notificationService) {}

    public function markSeen(): JsonResponse
    {
        $profileId = (int) session('active_profile_id');
        if ($profileId > 0) {
            $this->notificationService->markAllAsSeen($profileId);
        }

        return response()->json(['ok' => true]);
    }

    public function open(ProfileNotification $notification): RedirectResponse
    {
        if ((int) $notification->profile_id === (int) session('active_profile_id')) {
            $this->notificationService->markAsRead($notification);
        }

        $billId = $notification->payload['bill_id'] ?? null;
        if ($billId && !\App\Modules\Finance\Models\Bill::whereKey($billId)->exists()) {
            $notification->delete();

            return back()->with('error', 'Esta conta já foi excluída e a notificação foi removida.');
        }

        return redirect($notification->action_url);
    }

    public function storePushSubscription(Request $request): JsonResponse
    {
        $data = $request->validate([
            'profile_id' => 'required|integer|exists:profiles,id',
            'endpoint' => 'required|string',
            'keys.p256dh' => 'required|string',
            'keys.auth' => 'required|string',
            'content_encoding' => 'nullable|string|max:32',
            'device_label' => 'nullable|string|max:100',
            'receive_daily_summary' => 'boolean',
            'receive_partner_actions' => 'boolean',
        ]);

        PushSubscription::updateOrCreate(
            ['endpoint' => $data['endpoint']],
            [
                'profile_id' => $data['profile_id'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
                'device_label' => $data['device_label'] ?? null,
                'receive_daily_summary' => $data['receive_daily_summary'] ?? true,
                'receive_partner_actions' => $data['receive_partner_actions'] ?? true,
            ]
        );

        return response()->json(['ok' => true]);
    }

    public function getPushSubscription(Request $request): JsonResponse
    {
        $endpoint = $request->query('endpoint');
        if (!$endpoint) {
            return response()->json(['subscription' => null]);
        }

        $sub = PushSubscription::where('endpoint', $endpoint)->first();

        return response()->json([
            'subscription' => $sub ? [
                'profile_id' => $sub->profile_id,
                'device_label' => $sub->device_label ?? '',
                'receive_daily_summary' => (bool) $sub->receive_daily_summary,
                'receive_partner_actions' => (bool) $sub->receive_partner_actions,
            ] : null,
        ]);
    }

    public function destroyPushSubscription(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => 'required|string',
        ]);

        PushSubscription::where('endpoint', $data['endpoint'])->delete();

        return response()->json(['ok' => true]);
    }

    public function testPush(Request $request, WebPushService $webPushService): JsonResponse
    {
        $type = $request->input('type', 'single');

        if ($type === 'daily_summary') {
            Artisan::call('notifications:send-daily-summary', ['--force' => true]);
            return response()->json([
                'ok' => true,
                'message' => trim(Artisan::output()),
            ]);
        }

        $profileId = (int) ($request->input('profile_id') ?: session('active_profile_id'));
        $profile = Profile::find($profileId);

        if (!$profile) {
            return response()->json(['ok' => false, 'message' => 'Perfil não encontrado.'], 404);
        }

        $sent = $webPushService->sendToProfile($profile, [
            'title' => 'Teste do OrganizaCasal',
            'body' => "Notificação Web Push funcionando para {$profile->name}!",
            'url' => route('finance.bills.index', [], false),
            'tag' => 'test-push-' . now()->timestamp,
        ], 'any');

        return response()->json([
            'ok' => $sent > 0,
            'sent' => $sent,
            'message' => $sent > 0
                ? "Enviada para {$sent} dispositivo(s)."
                : 'Nenhum dispositivo inscrito para este perfil.',
        ]);
    }
}