<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuración general del sistema (fila única, id = 1).
 */
class Settings extends Model
{
    protected $table = 'settings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'id',
        'school_name',
        'school_phone',
        'school_email',
        'school_address',
        'currencies',
        'default_exchange_rate',
        'default_fee_due_day',
        'grace_days',
        'late_fee_percent',
        'default_monthly_fee',
        'reminder_days_before',
        'overdue_reminder_interval_days',
    ];

    protected $casts = [
        'currencies' => 'array',
        'default_exchange_rate' => 'float',
        'default_fee_due_day' => 'integer',
        'grace_days' => 'integer',
        'late_fee_percent' => 'float',
        'default_monthly_fee' => 'float',
        'reminder_days_before' => 'integer',
        'overdue_reminder_interval_days' => 'integer',
    ];

    /**
     * Retorna la fila única de configuración creándola con valores por defecto
     * si aún no existe.
     */
    public static function instance(): self
    {
        return static::query()->firstOrCreate(['id' => 1]);
    }
}