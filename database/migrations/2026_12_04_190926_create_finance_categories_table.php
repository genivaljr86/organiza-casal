<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('icon', 50)->default('bi-tag');
            $table->string('color', 20)->default('#6c757d');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $defaults = [
            ['name' => 'Moradia', 'icon' => 'bi-house-door', 'color' => '#0d6efd', 'position' => 1],
            ['name' => 'Alimentação', 'icon' => 'bi-basket', 'color' => '#198754', 'position' => 2],
            ['name' => 'Cartão de Crédito', 'icon' => 'bi-credit-card', 'color' => '#6f42c1', 'position' => 3],
            ['name' => 'Transporte', 'icon' => 'bi-car-front', 'color' => '#fd7e14', 'position' => 4],
            ['name' => 'Saúde', 'icon' => 'bi-heart-pulse', 'color' => '#dc3545', 'position' => 5],
            ['name' => 'Lazer', 'icon' => 'bi-controller', 'color' => '#20c997', 'position' => 6],
            ['name' => 'Eletrônicos', 'icon' => 'bi-laptop', 'color' => '#0dcaf0', 'position' => 7],
            ['name' => 'Serviços', 'icon' => 'bi-tools', 'color' => '#ffc107', 'position' => 8],
            ['name' => 'Geral', 'icon' => 'bi-tag', 'color' => '#adb5bd', 'position' => 9],
        ];

        $now = now();
        foreach ($defaults as $item) {
            DB::table('finance_categories')->insert(array_merge($item, [
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_categories');
    }
};