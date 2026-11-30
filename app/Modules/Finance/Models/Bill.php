<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\Profile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bill extends Model
{
    protected $table = 'finance_bills';

    protected $fillable = [
        'expense_id',
        'installment_number',
        'due_date',
        'amount',
        'status',
        'paid_at',
        'paid_by_profile_id',
    ];

    protected $casts = [
        'due_date' => 'date',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'paid_by_profile_id');
    }

    // Verifica se a fatura está atrasada (não paga e vencimento anterior a hoje)
    public function getIsOverdueAttribute(): bool
    {
        return $this->status !== 'paid' && $this->due_date->lt(today());
    }

    // Verifica se vence nos próximos 3 dias (incluindo hoje)
    public function getIsDueSoonAttribute(): bool
    {
        return $this->status !== 'paid'
            && $this->due_date->gte(today())
            && $this->due_date->lte(today()->addDays(3));
    }

    // Formata o rótulo da parcela (ex: "3/12" ou null se não for parcelada)
    public function getInstallmentLabelAttribute(): ?string
    {
        if ($this->expense->type !== 'installment' || !$this->installment_number) {
            return null;
        }

        return "{$this->installment_number}/{$this->expense->total_installments}";
    }

    /**
     * Retorna o valor efetivo da fatura considerando o escopo de visualização.
     * Em 'mine_and_house', contas compartilhadas da casa (profile_id null) valem 50%.
     */
    public function getAmountForScope(string $scope): float
    {
        $isSharedHouse = is_null($this->expense->profile_id);

        if ($scope === 'mine_and_house' && $isSharedHouse) {
            return round((float) $this->amount / 2, 2);
        }

        return (float) $this->amount;
    }
}