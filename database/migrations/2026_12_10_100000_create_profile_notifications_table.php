<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('profiles')->cascadeOnDelete();
            $table->string('dedupe_key', 100); // Ex: bill_overdue_49, bill_due_soon_52
            $table->string('channel_source', 40)->default('finance'); // finance, planning, system...
            $table->string('type', 40); // overdue, due_soon, needs_review
            $table->string('title', 160);
            $table->string('body', 255)->nullable();
            $table->string('action_url', 255); // Ex: /financas/contas?month=2026-12&bill=49
            $table->json('payload')->nullable(); // Metadados extras (bill_id, amount, due_date) para WebPush futuro
            $table->timestamp('seen_at')->nullable(); // Quando o usuário abriu o sino (zera o badge vermelho)
            $table->timestamp('read_at')->nullable(); // Quando o usuário clicou no item específico
            $table->timestamps();

            $table->unique(['profile_id', 'dedupe_key']);
            $table->index(['profile_id', 'seen_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_notifications');
    }
};