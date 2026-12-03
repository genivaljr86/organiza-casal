<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Criação das tabelas do módulo de Planejamento de Tarefas (Kanban):
 * - planning_boards: Quadros temáticos independentes (ex: Cozinha, Lavanderia, Viagem)
 * - planning_tasks: Cartões de tarefas distribuídos nas colunas Kanban
 * - planning_subtasks: Itens de checklist expansíveis dentro de cada tarefa
 */
return new class extends Migration
{
    /**
     * Executa a criação das tabelas planning_boards, planning_tasks e planning_subtasks.
     */
    public function up(): void
    {
        // 1. Quadros Kanban (ex: Cozinha, Lavanderia, Casamento, Viagem)
        Schema::create('planning_boards', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->string('description', 255)->nullable();
            $table->string('icon', 50)->default('bi-kanban'); // Classe Bootstrap Icons
            $table->string('color', 20)->default('#0d6efd'); // Cor de destaque na sidebar
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->index(['is_archived', 'position']);
        });

        // 2. Tarefas / Cartões do Kanban
        Schema::create('planning_tasks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('board_id')
                ->constrained('planning_boards')
                ->cascadeOnDelete();

            // Responsável pela tarefa (null = Compartilhada / Casa)
            $table->foreignId('profile_id')
                ->nullable()
                ->constrained('profiles')
                ->nullOnDelete();

            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->enum('status', ['not_started', 'in_progress', 'completed'])->default('not_started');
            $table->date('due_date')->nullable(); // Data estimada de conclusão
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['board_id', 'status', 'position']);
        });

        // 3. Subtarefas (Checklist com descrição expansível)
        Schema::create('planning_subtasks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('task_id')
                ->constrained('planning_tasks')
                ->cascadeOnDelete();

            $table->string('title', 150);
            $table->text('description')->nullable(); // Detalhes exibidos ao clicar para expandir
            $table->boolean('is_completed')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['task_id', 'position']);
        });
    }

    /**
     * Reverte a criação das tabelas na ordem inversa das chaves estrangeiras.
     */
    public function down(): void
    {
        Schema::dropIfExists('planning_subtasks');
        Schema::dropIfExists('planning_tasks');
        Schema::dropIfExists('planning_boards');
    }
};