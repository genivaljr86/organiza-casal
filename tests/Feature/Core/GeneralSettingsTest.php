<?php

namespace Tests\Feature\Core;

use App\Core\Models\Profile;
use App\Core\Models\SystemSetting;
use App\Core\Services\GoogleCalendarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Testes funcionais para a tela de Configurações Gerais (Core),
 * validando upload seguro do JSON da Service Account, extração de ID/URL
 * da Google Agenda, estado de configuração do serviço e remoção das credenciais.
 */
class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected Profile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->profile = Profile::create([
            'name' => 'Genival Jr',
            'badge_color' => '#0d6efd',
        ]);
    }

    /**
     * Garante que a página de Configurações Gerais carrega corretamente
     * e o GoogleCalendarService inicia como não configurado sem arquivos ou variáveis externas.
     */
    public function test_renders_general_settings_page_and_starts_unconfigured(): void
    {
        $calendarService = app(GoogleCalendarService::class);
        $this->assertFalse($calendarService->isConfigured());

        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->get(route('settings.index'));

        $response->assertOk()
            ->assertSee('Configurações Gerais')
            ->assertSee('Integração com Google Agenda')
            ->assertSee('Nenhum arquivo JSON de Service Account configurado.');
    }

    /**
     * Garante que o upload de um JSON válido de Service Account salva o arquivo em
     * storage privado, extrai o Calendar ID da URL e habilita o GoogleCalendarService.
     */
    public function test_uploads_service_account_json_and_extracts_calendar_id_from_url(): void
    {
        $validJson = json_encode([
            'type' => 'service_account',
            'project_id' => 'organiza-casal-prod',
            'private_key_id' => 'abc12345',
            'private_key' => "-----BEGIN PRIVATE KEY-----\nFAKE_KEY\n-----END PRIVATE KEY-----\n",
            'client_email' => 'bot-agenda@organiza-casal-prod.iam.gserviceaccount.com',
        ]);

        $file = UploadedFile::fake()->createWithContent('service-account.json', $validJson);
        $calendarUrl = 'https://calendar.google.com/calendar/embed?src=casal123%40group.calendar.google.com&ctz=America%2FSao_Paulo';

        $response = $this->withSession(['active_profile_id' => $this->profile->id])
            ->from(route('settings.index'))
            ->post(route('settings.google-calendar.update'), [
                'service_account_json' => $file,
                'calendar_url_or_id' => $calendarUrl,
            ]);

        $response->assertRedirect(route('settings.index'))
            ->assertSessionHas('success');

        Storage::disk('local')->assertExists(GoogleCalendarService::CREDENTIALS_RELATIVE_PATH);

        $this->assertEquals(
            'casal123@group.calendar.google.com',
            SystemSetting::getValue('google_calendar_id')
        );

        $this->assertTrue(app(GoogleCalendarService::class)->isConfigured());
    }

    /**
     * Garante que arquivos JSON inválidos são rejeitados com erro de validação
     * e que a remoção do JSON apaga o arquivo e desativa a integração.
     */
    public function test_rejects_invalid_json_and_allows_removing_stored_credentials(): void
    {
        $invalidFile = UploadedFile::fake()->createWithContent(
            'invalid.json',
            json_encode(['foo' => 'bar'])
        );

        $this->withSession(['active_profile_id' => $this->profile->id])
            ->from(route('settings.index'))
            ->post(route('settings.google-calendar.update'), [
                'service_account_json' => $invalidFile,
            ])
            ->assertRedirect(route('settings.index'))
            ->assertSessionHasErrors(['service_account_json']);

        Storage::disk('local')->assertMissing(GoogleCalendarService::CREDENTIALS_RELATIVE_PATH);

        // Simula credencial salva e valida remoção via DELETE
        Storage::disk('local')->put(
            GoogleCalendarService::CREDENTIALS_RELATIVE_PATH,
            json_encode(['type' => 'service_account'])
        );

        $this->withSession(['active_profile_id' => $this->profile->id])
            ->from(route('settings.index'))
            ->delete(route('settings.google-calendar.remove-json'))
            ->assertRedirect(route('settings.index'))
            ->assertSessionHas('success');

        Storage::disk('local')->assertMissing(GoogleCalendarService::CREDENTIALS_RELATIVE_PATH);
        $this->assertFalse(app(GoogleCalendarService::class)->isConfigured());
    }
}