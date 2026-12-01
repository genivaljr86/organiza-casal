<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Criação da tabela finance_incomes para armazenar as fontes de receita do casal
 * (salários recorrentes com vigência temporal e ganhos esporádicos como 13º, freelas ou extras).
 */
return new class extends Migration
{
    /**
     * Executa a criação da tabela finance_incomes.
     */
    public function up(): void
    {
        Schema::create('finance_incomes', function (Blueprint $table) {
            $table->id();

            // Perfil dono da receita (null caso seja uma renda extra conjunta da Casa)
            $table->foreignId('profile_id')
                ->nullable()
                ->constrained('profiles')
                ->nullOnDelete();

            $table->string('title', 100); // Ex: Salário UFSC, 13º Salário, Freela, 99/Uber
            $table->enum('type', ['fixed', 'one_off'])->default('fixed'); // 'fixed' = mensal recorrente | 'one_off' = avulsa no mês
            $table->decimal('amount', 10, 2); // Valor líquido recebido
            $table->unsignedTinyInteger('receipt_day')->default(5); // Dia previsto do recebimento (1 a 31)

            // Controle de vigência temporal para preservar o histórico em reajustes salariais
            $table->date('start_date'); // Primeiro dia do mês em que passa a valer
            $table->date('end_date')->nullable(); // Último dia do mês em que encerra (null = contínua)

            $table->boolean('is_active')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            // Índice composto para acelerar consultas mensais no Dashboard e no Simulador
            $table->index(['is_active', 'type', 'start_date', 'end_date']);
        });
    }

    /**
     * Reverte a criação da tabela finance_incomes.
     */
    public function down(): void
    {
        Schema::dropIfExists('finance_incomes');
    }
};