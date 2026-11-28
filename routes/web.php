<?php

use App\Core\Controllers\ProfileController;
use App\Modules\Finance\Controllers\DashboardController;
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
});