<?php

namespace App\Core\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Armazena configurações globais do sistema (chave-valor) editáveis pela UI.
 */
class SystemSetting extends Model
{
    protected $table = 'system_settings';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /**
     * Recupera o valor de uma configuração com fallback opcional.
     */
    public static function getValue(string $key, ?string $default = null): ?string
    {
        $record = static::find($key);

        return ($record && $record->value !== null && $record->value !== '')
            ? $record->value
            : $default;
    }

    /**
     * Persiste ou atualiza uma configuração no banco.
     */
    public static function setValue(string $key, ?string $value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }
}