<?php

namespace Tests\Feature\Core;

use App\Core\Models\Profile;
use App\Core\Models\ProfileNotification;
use App\Core\Models\PushSubscription;
use App\Core\Services\NotificationCenterService;
use App\Core\Services\WebPushService;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use App\Modules\Planning\Models\Board;
use App\Modules\Planning\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    use RefreshDatabase;

    protected Profile $profileA;
    protected Profile $profileB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->profileA = Profile::create([
            'name' => 'Genival Jr',
            'badge_color' => '#0d6efd',
        ]);

        $this->profileB = Profile::create([
            'name' => 'Parceira',
            'badge_color' => '#d63384',
        ]);
    }

    /**
     * Garante que a inscrição Web Push é criada, atualizada (preservando device_label)
     * e retornada corretamente pelo endpoint GET.
     */
    public function test_stores_updates_and_retrieves_push_subscription(): void
    {
        $endpoint = 'https://fcm.googleapis.com/fcm/send/fake-endpoint-123';

        $payload = [
            'profile_id' => $this->profileA->id,
            'endpoint' => $endpoint,
            'keys' => [
                'p256dh' => 'fake-p256dh-key',
                'auth' => 'fake-auth-token',
            ],
            'content_encoding' => 'aes128gcm',
            'device_label' => 'Chrome - Notebook Bazzite',
            'receive_daily_summary' => true,
            'receive_partner_actions' => true,
        ];

        // 1. Cria a inscrição
        $this->withSession(['active_profile_id' => $this->profileA->id])
            ->postJson(route('notifications.push.subscribe'), $payload)
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('push_subscriptions', [
            'profile_id' => $this->profileA->id,
            'endpoint' => $endpoint,
            'device_label' => 'Chrome - Notebook Bazzite',
            'receive_daily_summary' => true,
            'receive_partner_actions' => true,
        ]);

        // 2. Atualiza preferências e device_label para o mesmo endpoint
        $payload['profile_id'] = $this->profileB->id;
        $payload['device_label'] = 'Firefox - Celular';
        $payload['receive_daily_summary'] = false;

        $this->withSession(['active_profile_id' => $this->profileA->id])
            ->postJson(route('notifications.push.subscribe'), $payload)
            ->assertOk();

        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertDatabaseHas('push_subscriptions', [
            'profile_id' => $this->profileB->id,
            'endpoint' => $endpoint,
            'device_label' => 'Firefox - Celular',
            'receive_daily_summary' => false,
            'receive_partner_actions' => true,
        ]);

        // 3. Consulta pelo endpoint (usado pelo init() do Alpine.js)
        $this->withSession(['active_profile_id' => $this->profileA->id])
            ->getJson(route('notifications.push.show', ['endpoint' => $endpoint]))
            ->assertOk()
            ->assertJson([
                'subscription' => [
                    'profile_id' => $this->profileB->id,
                    'device_label' => 'Firefox - Celular',
                    'receive_daily_summary' => false,
                    'receive_partner_actions' => true,
                ],
            ]);
    }

    /**
     * Garante que o endpoint DELETE remove a inscrição corretamente.
     */
    public function test_unsubscribes_push_subscription(): void
    {
        $endpoint = 'https://fcm.googleapis.com/fcm/send/to-delete';

        PushSubscription::create([
            'profile_id' => $this->profileA->id,
            'endpoint' => $endpoint,
            'public_key' => 'key',
            'auth_token' => 'auth',
            'device_label' => 'Teste',
        ]);

        $this->withSession(['active_profile_id' => $this->profileA->id])
            ->deleteJson(route('notifications.push.unsubscribe'), [
                'endpoint' => $endpoint,
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseMissing('push_subscriptions', [
            'endpoint' => $endpoint,
        ]);
    }

    /**
     * Garante que o comando do resumo diário processa pendências e dispara
     * Web Push com a preferência 'daily_summary'.
     */
    public function test_daily_summary_command_dispatches_webpush_for_pending_items(): void
    {
        $expense = Expense::create([
            'title' => 'Energia Elétrica',
            'profile_id' => null, // Compartilhada (Casa)
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 180.00,
            'due_day' => today()->day,
            'start_date' => today(),
            'is_active' => true,
            'is_simulation' => false,
        ]);

        Bill::create([
            'expense_id' => $expense->id,
            'due_date' => today(),
            'amount' => 180.00,
            'status' => 'pending',
        ]);

        $board = Board::create(['title' => 'Casa']);
        Task::create([
            'board_id' => $board->id,
            'profile_id' => null,
            'title' => 'Comprar filtro de água',
            'status' => 'not_started',
            'due_date' => today(),
            'position' => 1,
        ]);

        $mockPush = Mockery::mock(WebPushService::class);
        $mockPush->shouldReceive('sendToProfile')
            ->twice() // 1 para profileA + 1 para profileB
            ->withArgs(function (Profile $profile, array $payload, string $preference) {
                return $preference === 'daily_summary'
                    && str_contains($payload['body'], '1 conta(s) vencendo hoje')
                    && str_contains($payload['body'], '1 tarefa(s) pendente(s)');
            })
            ->andReturn(1);

        $this->app->instance(WebPushService::class, $mockPush);

        $this->artisan('notifications:send-daily-summary')
            ->assertSuccessful();
    }

    /**
     * Garante que notifyPartner cria a notificação e dispara Web Push apenas
     * para o(s) outro(s) perfil(is), nunca para quem executou a ação.
     */
    public function test_notify_partner_only_notifies_other_profiles(): void
    {
        $mockPush = Mockery::mock(WebPushService::class);
        $mockPush->shouldReceive('sendToProfile')
            ->once()
            ->withArgs(function (Profile $profile, array $payload, string $preference) {
                return $profile->id === $this->profileB->id
                    && $preference === 'partner_actions'
                    && $payload['title'] === 'Genival Jr pagou uma conta';
            })
            ->andReturn(1);

        $this->app->instance(WebPushService::class, $mockPush);

        $service = app(NotificationCenterService::class);
        $service->notifyPartner(
            actorProfileId: $this->profileA->id,
            channelSource: 'finance',
            type: 'partner_bill_paid',
            title: 'Genival Jr pagou uma conta',
            body: 'Internet • R$ 120,00',
            actionUrl: '/financas/contas',
            payload: ['bill_id' => 1]
        );

        $this->assertDatabaseHas('profile_notifications', [
            'profile_id' => $this->profileB->id,
            'type' => 'partner_bill_paid',
            'title' => 'Genival Jr pagou uma conta',
        ]);

        $this->assertDatabaseMissing('profile_notifications', [
            'profile_id' => $this->profileA->id,
            'type' => 'partner_bill_paid',
        ]);
    }

    /**
     * Garante que o endpoint de teste de resumo diário responde com sucesso.
     */
    public function test_settings_page_and_push_test_endpoint(): void
    {
        $mockPush = Mockery::mock(WebPushService::class);
        $mockPush->shouldReceive('sendToProfile')
            ->once()
            ->andReturn(1);

        $this->app->instance(WebPushService::class, $mockPush);

        $this->withSession(['active_profile_id' => $this->profileA->id])
            ->postJson(route('notifications.push.test'), [
                'type' => 'single',
                'profile_id' => $this->profileA->id,
            ])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'sent' => 1,
            ]);
    }
}