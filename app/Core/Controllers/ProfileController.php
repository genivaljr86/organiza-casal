<?php

namespace App\Core\Controllers;

use App\Core\Models\Profile;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Controlador responsável pela tela inicial de seleção (estilo Netflix)
 * e pela personalização (nome, cor de destaque e foto) dos perfis do casal.
 */
class ProfileController extends Controller
{
    /**
     * Exibe a tela de escolha de perfis do casal.
     */
    public function index(): View
    {
        $profiles = Profile::orderBy('id')->get();

        return view('core.profiles.index', compact('profiles'));
    }

    /**
     * Registra o perfil selecionado na sessão ativa e redireciona para o painel financeiro.
     *
     * @param Profile $profile Perfil escolhido na tela inicial
     */
    public function select(Profile $profile): RedirectResponse
    {
        session(['active_profile_id' => $profile->id]);

        return redirect()->route('finance.bills.index');
    }

    /**
     * Atualiza o nome, a cor de identificação e a foto de avatar de um perfil.
     * Caso uma nova imagem seja enviada, remove o arquivo anterior do disco 'public'.
     *
     * @param Request $request Dados do formulário de edição de perfil
     * @param Profile $profile Perfil alvo da atualização
     */
    public function update(Request $request, Profile $profile): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'badge_color' => 'required|string|max:7',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        // Substitui a foto antiga no storage público caso um novo arquivo tenha sido enviado
        if ($request->hasFile('avatar')) {
            if ($profile->avatar_path) {
                Storage::disk('public')->delete($profile->avatar_path);
            }
            $data['avatar_path'] = $request->file('avatar')->store('avatars', 'public');
        }

        $profile->update([
            'name' => $data['name'],
            'badge_color' => $data['badge_color'],
            'avatar_path' => $data['avatar_path'] ?? $profile->avatar_path,
        ]);

        return back()->with('success', 'Perfil atualizado com sucesso!');
    }
}