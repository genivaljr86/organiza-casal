<?php

namespace Tests\Feature\Core;

use App\Core\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Testes de integração (Feature) do módulo Core de Perfis.
 * Valida a listagem estilo Netflix, a gravação do perfil ativo na sessão
 * e a atualização cadastral com upload de avatar no disco público.
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Garante que a tela inicial exibe os perfis cadastrados do casal.
     */
    public function test_displays_profile_selection_screen(): void
    {
        Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);
        Profile::create(['name' => 'Júlia', 'badge_color' => '#0d6efd']);

        $response = $this->get(route('profiles.index'));

        $response->assertStatus(200);
        $response->assertSee('Genival');
        $response->assertSee('Júlia');
    }

    /**
     * Verifica se clicar em um perfil salva seu ID na sessão e redireciona para o Dashboard.
     */
    public function test_selects_active_profile_in_session_and_redirects_to_dashboard(): void
    {
        $profile = Profile::create(['name' => 'Genival', 'badge_color' => '#e50914']);

        $response = $this->post(route('profiles.select', $profile));

        $response->assertRedirect(route('finance.bills.index'));
        $response->assertSessionHas('active_profile_id', $profile->id);
    }

    /**
     * Valida a atualização de nome, cor e foto de avatar de um perfil,
     * garantindo que a imagem antiga seja removida do storage público.
     */
    public function test_updates_profile_details_and_replaces_avatar(): void
    {
        Storage::fake('public');

        // Simula um avatar antigo já salvo no disco
        $oldFile = UploadedFile::fake()->image('old_avatar.jpg');
        $oldPath = $oldFile->store('avatars', 'public');

        $profile = Profile::create([
            'name' => 'Genival',
            'badge_color' => '#e50914',
            'avatar_path' => $oldPath,
        ]);

        // Envia uma nova foto e altera nome e cor
        $newAvatar = UploadedFile::fake()->image('new_avatar.png', 200, 200);

        $response = $this->put(route('profiles.update', $profile), [
            'name' => 'Genival Jr',
            'badge_color' => '#198754',
            'avatar' => $newAvatar,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $profile->refresh();

        $this->assertEquals('Genival Jr', $profile->name);
        $this->assertEquals('#198754', $profile->badge_color);
        $this->assertNotEquals($oldPath, $profile->avatar_path);

        // Confirma exclusão do arquivo antigo e existência do novo no storage fake
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($profile->avatar_path);
    }
}