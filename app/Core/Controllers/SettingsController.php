<?php

namespace App\Core\Controllers;

use App\Core\Models\Profile;
use App\Core\Models\SystemSetting;
use App\Core\Services\GoogleCalendarService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Gerencia as Configurações Gerais do OrganizaCasal (credenciais Google,
 * ID/URL da Agenda compartilhada e parâmetros globais da plataforma).
 */
class SettingsController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $profiles = Profile::orderBy('name')->get();

        $activeProfile = Profile::find(session('active_profile_id'));
        if (!$activeProfile) {
            return redirect()->route('profiles.index');
        }

        $relPath = GoogleCalendarService::CREDENTIALS_RELATIVE_PATH;
        $hasCredentials = Storage::disk('local')->exists($relPath);

        $serviceAccountMeta = null;
        if ($hasCredentials) {
            $decoded = json_decode((string) Storage::disk('local')->get($relPath), true);
            if (is_array($decoded)) {
                $serviceAccountMeta = [
                    'client_email' => $decoded['client_email'] ?? 'Não identificado',
                    'project_id' => $decoded['project_id'] ?? 'Não identificado',
                ];
            }
        }

        return view('core.settings.index', [
            'serviceAccountMeta' => $serviceAccountMeta,
            'hasCredentials' => $hasCredentials,
            'calendarId' => SystemSetting::getValue('google_calendar_id'),
            'profiles' => $profiles
        ]);
    }

    /**
     * Salva o arquivo JSON da Service Account e/ou atualiza o ID/URL da Google Agenda.
     */
    public function updateGoogleCalendar(Request $request): RedirectResponse
    {
        $request->validate([
            'service_account_json' => 'nullable|file|mimetypes:application/json,text/plain|max:512',
            'calendar_url_or_id' => 'nullable|string|max:500',
        ], [
            'service_account_json.mimetypes' => 'O arquivo deve ser um JSON válido da Service Account do Google.',
            'service_account_json.max' => 'O arquivo JSON não pode ultrapassar 512 KB.',
        ]);

        // 1. Valida e armazena o JSON da Service Account no disco privado
        if ($request->hasFile('service_account_json')) {
            $rawContent = $request->file('service_account_json')->get();
            $parsed = json_decode($rawContent, true);

            if (
                !is_array($parsed)
                || ($parsed['type'] ?? null) !== 'service_account'
                || empty($parsed['client_email'])
                || empty($parsed['private_key'])
            ) {
                $calendarService = app(GoogleCalendarService::class);
                $calendarService->resetClient();

                if ($calendarService->isConfigured()) {
                    \App\Modules\Finance\Models\Bill::where('status', '!=', 'paid')
                        ->whereHas('expense', fn ($q) => $q->where('is_simulation', false)->where('is_active', true))
                        ->each(fn ($bill) => $calendarService->syncBill($bill));

                    \Illuminate\Support\Facades\Artisan::call('finance:check-bills');
                }
                return back()
                    ->withInput()
                    ->withErrors([
                        'service_account_json' => 'JSON inválido: verifique se é a chave de uma Service Account (com client_email e private_key).',
                    ]);
            }

            Storage::disk('local')->put(
                GoogleCalendarService::CREDENTIALS_RELATIVE_PATH,
                $rawContent
            );
        }

        // 2. Normaliza e salva o ID ou URL da agenda
        $rawCalendar = trim((string) $request->input('calendar_url_or_id', ''));
        if ($rawCalendar !== '') {
            SystemSetting::setValue('google_calendar_id', $this->extractCalendarId($rawCalendar));
        }

        return back()->with('success', 'Configurações do Google Agenda salvas com sucesso!');
    }

    /**
     * Remove o JSON da Service Account do storage privado.
     */
    public function removeServiceAccountJson(): RedirectResponse
    {
        Storage::disk('local')->delete(GoogleCalendarService::CREDENTIALS_RELATIVE_PATH);

        return back()->with('success', 'Credenciais da Service Account removidas com sucesso.');
    }

    /**
     * Testa a conexão atual com a API do Google Calendar.
     */
    public function testGoogleCalendar(GoogleCalendarService $calendarService): RedirectResponse
    {
        $result = $calendarService->testConnection();

        return $result['ok']
            ? back()->with('success', $result['message'])
            : back()->with('error', $result['message']);
    }

    /**
     * Aceita tanto o Calendar ID direto (ex: abc@group.calendar.google.com ou email@gmail.com)
     * quanto URLs completas do Google Agenda (?cid=... em Base64 ou ?src=...).
     */
    protected function extractCalendarId(string $input): string
    {
        if (filter_var($input, FILTER_VALIDATE_URL)) {
            $query = parse_url($input, PHP_URL_QUERY);
            if ($query) {
                parse_str($query, $params);

                if (!empty($params['src'])) {
                    return trim((string) $params['src']);
                }

                if (!empty($params['cid'])) {
                    $decoded = base64_decode((string) $params['cid'], true);
                    if ($decoded !== false && str_contains($decoded, '@')) {
                        return trim($decoded);
                    }
                }
            }
        }

        return $input;
    }
}