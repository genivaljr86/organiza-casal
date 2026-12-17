<?php

use App\Core\Controllers\ProfileController;
use App\Core\Controllers\NotificationController;
use App\Core\Controllers\SettingsController;
use App\Modules\Finance\Controllers\BillController;
use App\Modules\Finance\Controllers\SimulatorController;
use App\Modules\Finance\Controllers\IncomeController;
use App\Modules\Planning\Controllers\PlanningController;
use Illuminate\Support\Facades\Route;

// Core: Configurações
Route::prefix('configuracoes')->name('settings.')->group(function () {
    Route::get('/', [SettingsController::class, 'index'])->name('index');
    Route::post('/google-calendar', [SettingsController::class, 'updateGoogleCalendar'])->name('google-calendar.update');
    Route::post('/google-calendar/testar', [SettingsController::class, 'testGoogleCalendar'])->name('google-calendar.test');
    Route::delete('/google-calendar/json', [SettingsController::class, 'removeServiceAccountJson'])->name('google-calendar.remove-json');
});

// Core: Notificações
Route::post('/notificacoes/marcar-vistas', [NotificationController::class, 'markSeen'])->name('notifications.mark-seen');
Route::get('/notificacoes/{notification}/abrir', [NotificationController::class, 'open'])->name('notifications.open');
Route::post('/notificacoes/push/inscrever', [NotificationController::class, 'storePushSubscription'])->name('notifications.push.subscribe');
Route::delete('/notificacoes/push/inscrever', [NotificationController::class, 'destroyPushSubscription'])->name('notifications.push.unsubscribe');
Route::post('/notificacoes/push/testar', [NotificationController::class, 'testPush'])->name('notifications.push.test');
Route::get('/notificacoes/push/inscricao', [NotificationController::class, 'getPushSubscription'])->name('notifications.push.show');

// Core: Seleção e gestão de perfis
Route::get('/', [ProfileController::class, 'index'])->name('profiles.index');
Route::post('/profiles/{profile}/select', [ProfileController::class, 'select'])->name('profiles.select');
Route::put('/profiles/{profile}', [ProfileController::class, 'update'])->name('profiles.update');

// Módulo 1: Financeiro
Route::prefix('financas')->name('finance.')->group(function () {
    // Controle de Contas e Receitas Mensais
    Route::get('/contas', [BillController::class, 'index'])->name('bills.index');
    Route::post('/despesas', [BillController::class, 'storeExpense'])->name('expenses.store');
    Route::get('/faturas/{bill}', [BillController::class, 'showBill'])->name('bills.show');
    Route::put('/faturas/{bill}/detalhes', [BillController::class, 'updateDetails'])->name('bills.update-details');
    Route::post('/faturas/{bill}/pagar', [BillController::class, 'togglePay'])->name('bills.toggle-pay');
    Route::delete('/despesas/{expense}', [BillController::class, 'destroyExpense'])->name('expenses.destroy');

    // Simulador de Impacto Futuro
    Route::get('/simulador', [SimulatorController::class, 'index'])->name('simulator.index');
    Route::post('/simulador', [SimulatorController::class, 'store'])->name('simulator.store');
    Route::post('/simulador/{expense}/promote', [SimulatorController::class, 'promote'])->name('simulator.promote');
    Route::delete('/simulador/{expense}', [SimulatorController::class, 'destroy'])->name('simulator.destroy');

    // Rotas de Receitas e Saldo Livre
    Route::post('/receitas', [IncomeController::class, 'store'])->name('incomes.store');
    Route::put('/receitas/{income}/reajustar', [IncomeController::class, 'adjust'])->name('incomes.adjust');
    Route::delete('/receitas/{income}', [IncomeController::class, 'destroy'])->name('incomes.destroy');
});

// Módulo 2: Planejamento
Route::prefix('planejamento')->name('planning.')->group(function () {
    Route::get('/{board?}', [PlanningController::class, 'index'])->name('index');

    // Quadros
    Route::post('/quadros', [PlanningController::class, 'storeBoard'])->name('boards.store');
    Route::put('/quadros/{board}', [PlanningController::class, 'updateBoard'])->name('boards.update');
    Route::post('/quadros/{board}/arquivar', [PlanningController::class, 'toggleArchiveBoard'])->name('boards.archive');
    Route::delete('/quadros/{board}', [PlanningController::class, 'destroyBoard'])->name('boards.destroy');

    // Tarefas
    Route::post('/quadros/{board}/tarefas', [PlanningController::class, 'storeTask'])->name('tasks.store');
    Route::put('/tarefas/{task}', [PlanningController::class, 'updateTask'])->name('tasks.update');
    Route::post('/tarefas/{task}/mover', [PlanningController::class, 'moveTask'])->name('tasks.move');
    Route::delete('/tarefas/{task}', [PlanningController::class, 'destroyTask'])->name('tasks.destroy');
    Route::patch('/tarefas/reordenar', [PlanningController::class, 'reorderTasks'])->name('tasks.reorder');

    // Subtarefas
    Route::post('/tarefas/{task}/subtarefas', [PlanningController::class, 'storeSubtask'])->name('subtasks.store');
    Route::put('/subtarefas/{subtask}', [PlanningController::class, 'updateSubtask'])->name('subtasks.update');
    Route::post('/subtarefas/{subtask}/toggle', [PlanningController::class, 'toggleSubtask'])->name('subtasks.toggle');
    Route::delete('/subtarefas/{subtask}', [PlanningController::class, 'destroySubtask'])->name('subtasks.destroy');
});