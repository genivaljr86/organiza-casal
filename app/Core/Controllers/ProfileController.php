<?php

namespace App\Core\Controllers;

use App\Core\Models\Profile;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function index()
    {
        $profiles = Profile::orderBy('id')->get();
        return view('core.profiles.index', compact('profiles'));
    }

    public function select(Profile $profile)
    {
        session(['active_profile_id' => $profile->id]);
        
        return redirect()->route('finance.dashboard');
    }

    public function update(Request $request, Profile $profile)
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'badge_color' => 'required|string|max:7',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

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