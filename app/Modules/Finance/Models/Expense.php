<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\Profile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo "Contrato" da despesa (finance_expenses).
 * Define a regra base de uma conta fixa, variável ou parcelada,
 * a partir da qual as ocorrências mensais (Bill) são geradas.
 *
 * @property int $id
 * @property int|null $profile_id ID do perfil responsável (null = Compartilhada/Casa)
 * @property string $title Descrição da despesa (ex: Aluguel, Luz, Geladeira)
 * @property string $category Categoria financeira
 * @property string $type Tipo de recorrência: 'fixed', 'variable' ou 'installment'
 * @property float $base_amount Valor padrão ou estimado da parcela
 * @property int|null $total_installments Total de parcelas (quando type = 'installment')
 * @property int $due_day Dia padrão de vencimento no mês (1 a 31)
 * @property \Illuminate\Support\Carbon $start_date Data de início da vigência
 * @property bool $is_active Indica se a despesa recorrente continua gerando faturas futuras
 * @property bool $is_simulation Indica se é apenas um cenário rascunho no Simulador
 * @property string|null $notes Observações adicionais sobre a despesa
 * @property-read string $owner_name
 * @property-read string $owner_color
 */
class Expense extends Model
{
    protected $table = 'finance_expenses';

    protected $fillable = [
        'profile_id',
        'title',
        'category',
        'type',
        'base_amount',
        'total_installments',
        'due_day',
        'start_date',
        'is_active',
        'is_simulation',
        'notes',
    ];

    protected $casts = [
        'base_amount' => 'decimal:2',
        'start_date' => 'date',
        'is_active' => 'boolean',
        'is_simulation' => 'boolean',
    ];

    /**
     * Relacionamento: perfil individual dono da despesa (ou null quando é da Casa).
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    /**
     * Relacionamento: faturas/ocorrências mensais vinculadas a este contrato de despesa.
     */
    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class, 'expense_id');
    }

    /**
     * Accessor ($expense->owner_name): retorna o nome do perfil responsável
     * ou 'Casa' quando a despesa é compartilhada.
     */
    public function getOwnerNameAttribute(): string
    {
        return $this->profile ? $this->profile->name : 'Casa';
    }

    /**
     * Accessor ($expense->owner_color): retorna a cor de destaque do perfil
     * ou verde esmeralda (#10b981) para despesas compartilhadas da Casa.
     */
    public function getOwnerColorAttribute(): string
    {
        return $this->profile ? $this->profile->badge_color : '#10b981';
    }
}