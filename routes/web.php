<?php

use App\Core\Controllers\ProfileController;
use App\Modules\Finance\Controllers\DashboardController;
use App\Modules\Finance\Controllers\SimulatorController;
use App\Modules\Finance\Controllers\IncomeController;
use Illuminate\Support\Facades\Route;

// Core: Seleção e gestão de perfis
Route::get('/', [ProfileController::class, 'index'])->name('profiles.index');
Route::post('/profiles/{profile}/select', [ProfileController::class, 'select'])->name('profiles.select');
Route::put('/profiles/{profile}', [ProfileController::class, 'update'])->name('profiles.update');

// Módulo 1: Financeiro
Route::prefix('financas')->name('finance.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/expenses', [DashboardController::class, 'storeExpense'])->name('expenses.store');
    Route::delete('/expenses/{expense}', [DashboardController::class, 'destroyExpense'])->name('expenses.destroy');
    Route::post('/bills/{bill}/toggle-pay', [DashboardController::class, 'togglePay'])->name('bills.toggle-pay');
    Route::put('/bills/{bill}/amount', [DashboardController::class, 'updateAmount'])->name('bills.update-amount');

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