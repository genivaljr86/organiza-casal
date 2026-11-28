<?php

namespace Database\Seeders;

use App\Core\Models\Profile;
use App\Modules\Finance\Models\Bill;
use App\Modules\Finance\Models\Expense;
use Illuminate\Database\Seeder;

class FinanceDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Expense::count() > 0) {
            return;
        }

        $profiles = Profile::orderBy('id')->get();
        $firstProfile = $profiles->first();
        $secondProfile = $profiles->skip(1)->first();

        // 1. Conta Fixa da Casa (Internet)
        $internet = Expense::create([
            'profile_id' => null, // Compartilhada
            'title' => 'Internet Fibra',
            'category' => 'Moradia',
            'type' => 'fixed',
            'base_amount' => 119.90,
            'due_day' => 15,
            'start_date' => now()->startOfMonth(),
        ]);

        Bill::create([
            'expense_id' => $internet->id,
            'due_date' => now()->setDay(15),
            'amount' => 119.90,
            'status' => 'pending',
        ]);

        // 2. Conta Variável da Casa (Energia Elétrica - aguardando edição de valor)
        $luz = Expense::create([
            'profile_id' => null,
            'title' => 'Energia Elétrica (Celesc)',
            'category' => 'Moradia',
            'type' => 'variable',
            'base_amount' => 180.00, // Média estimada
            'due_day' => 20,
            'start_date' => now()->startOfMonth(),
        ]);

        Bill::create([
            'expense_id' => $luz->id,
            'due_date' => now()->setDay(20),
            'amount' => 180.00,
            'status' => 'needs_review', // Alerta para editar o valor real da fatura!
        ]);

        // 3. Conta Parcelada do Perfil 1 (Ex: 6 parcelas a partir deste mês)
        if ($firstProfile) {
            $parcelada = Expense::create([
                'profile_id' => $firstProfile->id,
                'title' => 'Notebook / Upgrade PC',
                'category' => 'Eletrônicos',
                'type' => 'installment',
                'base_amount' => 350.00,
                'total_installments' => 6,
                'due_day' => 10,
                'start_date' => now()->startOfMonth(),
            ]);

            for ($i = 1; $i <= 6; $i++) {
                Bill::create([
                    'expense_id' => $parcelada->id,
                    'installment_number' => $i,
                    'due_date' => now()->startOfMonth()->addMonths($i - 1)->setDay(10),
                    'amount' => 350.00,
                    'status' => 'pending',
                ]);
            }
        }

        // 4. Conta Atrasada do Perfil 2 (Venceu há 2 dias)
        if ($secondProfile) {
            $atrasada = Expense::create([
                'profile_id' => $secondProfile->id,
                'title' => 'Plano de Celular',
                'category' => 'Serviços',
                'type' => 'fixed',
                'base_amount' => 59.90,
                'due_day' => max(1, now()->subDays(2)->day),
                'start_date' => now()->startOfMonth(),
            ]);

            Bill::create([
                'expense_id' => $atrasada->id,
                'due_date' => now()->subDays(2),
                'amount' => 59.90,
                'status' => 'pending',
            ]);
        }
    }
}