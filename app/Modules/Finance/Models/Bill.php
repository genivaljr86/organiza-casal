<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\Profile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo "Ocorrência Mensal" / Fatura (finance_bills).
 * Representa cada boleto, conta recorrente ou parcela específica em um determinado mês.
 *
 * @property int $id
 * @property int $expense_id Chave estrangeira para o contrato da despesa (Expense)
 * @property int|null $installment_number Número da parcela atual (ex: 3)
 * @property \Illuminate\Support\Carbon $due_date Data exata de vencimento no mês
 * @property float $amount Valor efetivo da fatura
 * @property string $status Estado do pagamento: 'pending', 'needs_review' ou 'paid'
 * @property \Illuminate\Support\Carbon|null $paid_at Data/hora em que foi marcada como paga
 * @property int|null $paid_by_profile_id ID do perfil que efetuou o pagamento
 * @property-read bool $is_overdue
 * @property-read bool $is_due_soon
 * @property-read string|null $installment_label
 */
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
        'google_event_id',
        'notes',
    ];

    protected $casts = [
        'due_date' => 'date',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    /**
     * Relacionamento: contrato de despesa que originou esta fatura.
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }

    /**
     * Relacionamento: perfil do casal que realizou a baixa do pagamento.
     */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'paid_by_profile_id');
    }

    /**
     * Accessor ($bill->is_overdue): calcula em tempo real se a fatura está atrasada
     * (não paga e com data de vencimento anterior ao dia atual).
     */
    public function getIsOverdueAttribute(): bool
    {
        return $this->status !== 'paid' && $this->due_date->lt(today());
    }

    /**
     * Accessor ($bill->is_due_soon): verifica se a fatura não está paga
     * e vence hoje ou nos próximos 3 dias.
     */
    public function getIsDueSoonAttribute(): bool
    {
        return $this->status !== 'paid'
            && $this->due_date->gte(today())
            && $this->due_date->lte(today()->addDays(3));
    }

    /**
     * Accessor ($bill->installment_label): formata o indicador da parcela (ex: "3/12")
     * quando a despesa é parcelada, ou retorna null para contas fixas/variáveis.
     */
    public function getInstallmentLabelAttribute(): ?string
    {
        if ($this->expense->type !== 'installment' || !$this->installment_number) {
            return null;
        }

        return "{$this->installment_number}/{$this->expense->total_installments}";
    }

    /**
     * Retorna o valor efetivo da fatura considerando o escopo de visualização ativo.
     * Em 'mine_and_house', contas compartilhadas da casa (profile_id null) valem 50%.
     *
     * @param string $scope Escopo ativo: 'all', 'mine_and_house' ou 'only_mine'
     * @return float Valor proporcional da fatura para o escopo informado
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