<?php

namespace App\Modules\Finance\Models;

use App\Core\Models\Profile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Modelo que representa uma fonte de receita do casal (finance_incomes).
 * Suporta rendas fixas recorrentes com vigência temporal (start_date/end_date)
 * e entradas esporádicas pontuais (one_off), como 13º salário, freelas ou bônus.
 *
 * @property int $id
 * @property int|null $profile_id ID do perfil beneficiário (null = Renda conjunta da Casa)
 * @property string $title Descrição da receita (ex: Salário UFSC, Freela, 13º)
 * @property string $type Tipo de entrada: 'fixed' (recorrente mensal) ou 'one_off' (avulsa no mês)
 * @property float $amount Valor líquido da receita
 * @property int $receipt_day Dia previsto para recebimento no mês (1 a 31)
 * @property \Illuminate\Support\Carbon $start_date Data de início da vigência
 * @property \Illuminate\Support\Carbon|null $end_date Data de encerramento da vigência (null = contínua)
 * @property bool $is_active Indica se a receita está ativa no orçamento
 * @property string|null $notes Observações adicionais sobre a fonte de renda
 * @property-read string $owner_name
 * @property-read string $owner_color
 */
class Income extends Model
{
    protected $table = 'finance_incomes';

    protected $fillable = [
        'profile_id',
        'title',
        'type',
        'amount',
        'receipt_day',
        'start_date',
        'end_date',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
    ];

    /**
     * Relacionamento: perfil individual dono da receita (ou null quando é conjunta da Casa).
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    /**
     * Accessor ($income->owner_name): retorna o nome do perfil beneficiário
     * ou 'Casa' quando for uma renda extra conjunta.
     */
    public function getOwnerNameAttribute(): string
    {
        return $this->profile ? $this->profile->name : 'Casa';
    }

    /**
     * Accessor ($income->owner_color): retorna a cor de destaque do perfil
     * ou verde esmeralda (#10b981) para receitas conjuntas da Casa.
     */
    public function getOwnerColorAttribute(): string
    {
        return $this->profile ? $this->profile->badge_color : '#10b981';
    }

    /**
     * Retorna o valor efetivo da receita considerando o escopo de visualização ativo.
     * Em 'mine_and_house', receitas conjuntas da casa (profile_id null) valem 50%.
     *
     * @param string $scope Escopo ativo: 'all', 'mine_and_house' ou 'only_mine'
     * @return float Valor proporcional da receita para o escopo informado
     */
    public function getAmountForScope(string $scope): float
    {
        $isSharedHouse = is_null($this->profile_id);

        if ($scope === 'mine_and_house' && $isSharedHouse) {
            return round((float) $this->amount / 2, 2);
        }

        return (float) $this->amount;
    }
}