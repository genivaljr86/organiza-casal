<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->nullable()->constrained('profiles')->nullOnDelete();
            $table->string('title');
            $table->string('category')->default('Geral'); // Ex: Moradia, Lazer, Transporte, Cartão
            $table->enum('type', ['fixed', 'variable', 'installment']);
            $table->decimal('base_amount', 10, 2)->default(0); // Valor fixo, valor da parcela ou estimativa inicial
            $table->unsignedInteger('total_installments')->nullable(); // Preenchido apenas se type = installment
            $table->unsignedTinyInteger('due_day'); // Dia do mês (1 a 31)
            $table->date('start_date'); // Mês/ano de início
            $table->boolean('is_active')->default(true); // Para encerrar contas fixas/variáveis antigas
            $table->boolean('is_simulation')->default(false); // Separa simulações das contas reais
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_expenses');
    }
};