<?php

namespace App\Core\Controllers;

use App\Core\Models\ProfileNotification;
use App\Core\Services\NotificationCenterService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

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
}