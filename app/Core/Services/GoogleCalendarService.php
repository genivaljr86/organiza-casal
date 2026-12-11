<?php

namespace App\Core\Services;

use App\Core\Models\SystemSetting;
use App\Modules\Finance\Models\Bill;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;
use Google\Service\Calendar\Event as GoogleEvent;
use Google\Service\Calendar\EventDateTime;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Serviço centralizado de integração com o Google Agenda via Service Account.
 * Sincroniza faturas pendentes com eventos de dia inteiro na agenda compartilhada,
 * cria o resumo diário de atrasadas e remove automaticamente eventos pagos/descartados.
 */
class GoogleCalendarService
{
    /**
     * Caminho relativo no disco 'local' (storage/app) onde o JSON da Service Account é armazenado.
     */
    public const CREDENTIALS_RELATIVE_PATH = 'private/google-service-account.json';

    protected ?GoogleCalendar $calendar = null;

    /**
     * Verifica se o arquivo JSON da Service Account e o ID da agenda estão configurados.
     */
    public function isConfigured(): bool
    {
        return Storage::disk('local')->exists(self::CREDENTIALS_RELATIVE_PATH)
            && !empty($this->getCalendarId());
    }

    /**
     * Testa a conexão com a API do Google Calendar e retorna o nome da agenda configurada.
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'message' => 'Envie o arquivo JSON da Service Account e informe o ID/URL da agenda antes de testar.',
            ];
        }

        try {
            $this->resetClient();
            $calendar = $this->client()->calendars->get((string) $this->getCalendarId());

            return [
                'ok' => true,
                'message' => "Conectado com sucesso à agenda: {$calendar->getSummary()}",
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Falha ao conectar no Google Agenda: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Limpa a instância em cache do cliente Google (útil após trocar o JSON na tela de configurações).
     */
    public function resetClient(): void
    {
        $this->calendar = null;
    }

    /**
     * Sincroniza uma fatura (Bill) com o Google Agenda:
     * - Se for simulação ou já estiver paga ('paid'), remove o evento existente (se houver).
     * - Se estiver pendente ('pending' ou 'needs_review'), cria ou atualiza o evento na data de vencimento.
     */
    public function syncBill(Bill $bill): void
    {
        if (!$this->isConfigured()) {
            return;
        }

        $bill->loadMissing('expense.profile');
        $expense = $bill->expense;

        // Simulações não poluem a agenda; faturas pagas têm o lembrete removido
        if (!$expense || $expense->is_simulation || $bill->status === 'paid') {
            $this->deleteBillEvent($bill);
            return;
        }

        $calendarId = (string) $this->getCalendarId();
        $eventData = $this->buildBillEvent($bill);

        try {
            $service = $this->client();

            if ($bill->google_event_id) {
                try {
                    $service->events->update($calendarId, $bill->google_event_id, $eventData);
                    return;
                } catch (GoogleServiceException $e) {
                    // Se o evento foi apagado manualmente no Google Agenda, recria abaixo
                    if ($e->getCode() !== 404 && $e->getCode() !== 410) {
                        throw $e;
                    }
                }
            }

            $created = $service->events->insert($calendarId, $eventData);

            // Salva silenciosamente para não disparar o BillObserver em loop
            $bill->forceFill(['google_event_id' => $created->getId()])->saveQuietly();
        } catch (\Throwable $e) {
            Log::error("Google Calendar syncBill falhou (Bill #{$bill->id}): " . $e->getMessage());
        }
    }

    /**
     * Remove o evento da fatura no Google Agenda e limpa o google_event_id no banco.
     */
    public function deleteBillEvent(Bill $bill): void
    {
        if (!$bill->google_event_id || !$this->isConfigured()) {
            return;
        }

        $calendarId = (string) $this->getCalendarId();

        try {
            $this->client()->events->delete($calendarId, $bill->google_event_id);
        } catch (GoogleServiceException $e) {
            // 404/410 significa que o evento já não existe na agenda
            if ($e->getCode() !== 404 && $e->getCode() !== 410) {
                Log::error("Google Calendar deleteBillEvent falhou (Bill #{$bill->id}): " . $e->getMessage());
                return;
            }
        } catch (\Throwable $e) {
            Log::error("Google Calendar deleteBillEvent falhou (Bill #{$bill->id}): " . $e->getMessage());
            return;
        }

        if ($bill->exists) {
            $bill->forceFill(['google_event_id' => null])->saveQuietly();
        }
    }

    /**
     * Monta o payload do evento de dia inteiro (all-day) com alertas nativos do Google Agenda.
     */
    protected function buildBillEvent(Bill $bill): GoogleEvent
    {
        $expense = $bill->expense;
        $installmentText = $bill->installment_label ? " ({$bill->installment_label})" : '';
        $amountFormatted = 'R$ ' . number_format((float) $bill->amount, 2, ',', '.');

        $prefix = $bill->status === 'needs_review' ? '⚠️ [Confirmar Valor]' : '💰';
        $summary = "{$prefix} {$expense->title}{$installmentText} - {$amountFormatted}";

        $descriptionLines = [
            "Responsável: {$expense->owner_name}",
            "Categoria: {$expense->category}",
            "Status: " . ($bill->status === 'needs_review' ? 'Aguardando confirmação do valor exato' : 'Pendente de pagamento'),
            "Valor: {$amountFormatted}",
        ];

        if (!empty($expense->notes)) {
            $descriptionLines[] = "Observações: {$expense->notes}";
        }

        $startDate = $bill->due_date->format('Y-m-d');
        $endDate = $bill->due_date->copy()->addDay()->format('Y-m-d');

        return new GoogleEvent([
            'summary' => $summary,
            'description' => implode("\n", $descriptionLines),
            'start' => new EventDateTime(['date' => $startDate]),
            'end' => new EventDateTime(['date' => $endDate]),
            // Cor 6 (Tangerina) se aguarda valor; Cor 5 (Banana) padrão
            'colorId' => $bill->status === 'needs_review' ? '6' : '5',
            'reminders' => [
                'useDefault' => true,
            ],
        ]);
    }

    /**
     * Instancia e autentica o cliente Google Calendar via Service Account armazenada.
     */
    protected function client(): GoogleCalendar
    {
        if ($this->calendar instanceof GoogleCalendar) {
            return $this->calendar;
        }

        $client = new GoogleClient();
        $client->setApplicationName(config('app.name', 'OrganizaCasal'));
        $client->setAuthConfig($this->resolveCredentialsPath());
        $client->setScopes([GoogleCalendar::CALENDAR]);

        $this->calendar = new GoogleCalendar($client);

        return $this->calendar;
    }

    /**
     * Retorna o Calendar ID salvo nas Configurações Gerais.
     */
    protected function getCalendarId(): ?string
    {
        return SystemSetting::getValue('google_calendar_id');
    }

    /**
     * Resolve o caminho absoluto do JSON da Service Account no storage privado.
     */
    protected function resolveCredentialsPath(): string
    {
        return Storage::disk('local')->path(self::CREDENTIALS_RELATIVE_PATH);
    }

    /**
     * Limpa o resumo diário do dia anterior e, caso existam contas atrasadas,
     * cria ou atualiza o evento pontual de alerta para hoje.
     *
     * @param \Illuminate\Support\Collection<int, Bill> $overdue
     */
    public function syncOverdueSummary($overdue): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        // Sempre remove o alerta diário de ontem para manter a agenda limpa
        $this->deleteOverdueSummaryForDate(now()->subDay());

        // Se não há contas atrasadas hoje, remove eventual alerta criado mais cedo e encerra
        if ($overdue->isEmpty()) {
            $this->deleteOverdueSummaryForDate(now());
            return false;
        }

        $calendarId = (string) $this->getCalendarId();
        // Apenas caracteres base32hex (a-v e 0-9) exigidos pela API do Google Calendar
        $eventId = $this->overdueSummaryEventId(now());

        // Inicia em 20 min: com o lembrete padrão de 10 min antes da agenda, toca 10 min após rodar
        $start = now()->addMinutes(20);
        $end = $start->copy()->addMinutes(15);

        $totalAmount = $overdue->sum(fn (Bill $b) => (float) $b->amount);
        $totalFormatted = 'R$ ' . number_format($totalAmount, 2, ',', '.');
        $summary = "🚨 Contas atrasadas ({$overdue->count()}) - {$totalFormatted}";

        $lines = [];
        foreach ($overdue as $bill) {
            $amount = 'R$ ' . number_format((float) $bill->amount, 2, ',', '.');
            $parcel = $bill->installment_label ? " ({$bill->installment_label})" : '';
            $lines[] = "• {$bill->expense->title}{$parcel} — {$amount} (venceu {$bill->due_date->format('d/m')})";
        }

        $lines[] = "";
        $lines[] = str_repeat('─', 28);
        $lines[] = "Acesse o OrganizaCasal para registrar o pagamento.";

        $eventData = new GoogleEvent([
            'id' => $eventId,
            'summary' => $summary,
            'description' => implode("\n", $lines),
            'start' => new EventDateTime([
                'dateTime' => $start->toRfc3339String(),
                'timeZone' => config('app.timezone', 'America/Sao_Paulo'),
            ]),
            'end' => new EventDateTime([
                'dateTime' => $end->toRfc3339String(),
                'timeZone' => config('app.timezone', 'America/Sao_Paulo'),
            ]),
            'colorId' => '11', // Tomate (Vermelho)
            'reminders' => [
                'useDefault' => true,
            ],
        ]);

        try {
            $service = $this->client();

            try {
                $service->events->patch($calendarId, $eventId, $eventData);
            } catch (GoogleServiceException $e) {
                if ($e->getCode() === 404) {
                    $service->events->insert($calendarId, $eventData);
                } else {
                    throw $e;
                }
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('Google Calendar syncOverdueSummary falhou: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Remove o evento de resumo diário de atrasadas de uma data específica, se existir.
     */
    protected function deleteOverdueSummaryForDate(\Illuminate\Support\Carbon $date): void
    {
        $calendarId = (string) $this->getCalendarId();
        $eventId = $this->overdueSummaryEventId($date);

        try {
            $this->client()->events->delete($calendarId, $eventId);
        } catch (GoogleServiceException $e) {
            // 404 ou 410 significa que não havia resumo naquela data (comportamento esperado)
            if ($e->getCode() !== 404 && $e->getCode() !== 410) {
                Log::warning("Falha ao limpar resumo diário ({$eventId}): " . $e->getMessage());
            }
        } catch (\Throwable $e) {
            Log::warning("Falha ao limpar resumo diário ({$eventId}): " . $e->getMessage());
        }
    }

    /**
     * Gera o ID determinístico em base32hex (a-v e 0-9) para o resumo diário de uma data.
     */
    protected function overdueSummaryEventId(\Illuminate\Support\Carbon $date): string
    {
        return 'ocatrasadas' . $date->format('Ymd');
    }
}