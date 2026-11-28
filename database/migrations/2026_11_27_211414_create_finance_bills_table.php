<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained('finance_expenses')->cascadeOnDelete();
            $table->unsignedInteger('installment_number')->nullable(); // Ex: 1, 2, 3...
            $table->date('due_date'); // Data exata do vencimento neste mês
            $table->decimal('amount', 10, 2);
            $table->enum('status', ['pending', 'needs_review', 'paid'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by_profile_id')->nullable()->constrained('profiles')->nullOnDelete();
            $table->timestamps();

            // Índice para acelerar buscas mensais no dashboard e simulador
            $table->index(['due_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_bills');
    }
};