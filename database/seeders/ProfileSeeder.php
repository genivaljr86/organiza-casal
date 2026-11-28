<?php

namespace Database\Seeders;

use App\Core\Models\Profile;
use Illuminate\Database\Seeder;

class ProfileSeeder extends Seeder
{
    public function run(): void
    {
        if (Profile::count() === 0) {
            Profile::create([
                'name' => 'Genival',
                'badge_color' => '#3b82f6', // Azul
            ]);

            Profile::create([
                'name' => 'Parceira',
                'badge_color' => '#ec4899', // Rosa
            ]);
        }
    }
}