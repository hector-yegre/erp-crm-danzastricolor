<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Configuración general del sistema (fila única, id = 1).
 */
class Settings extends Model
{
    public const DEFAULT_LOGO_PUBLIC_PATH = 'images/logos_escuela/tricolor_fondo_blanco.jpeg';

    protected $table = 'settings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'id',
        'school_name',
        'school_logo',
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

    /**
     * Lectura tolerante a fallos (útil durante boot de paneles o migraciones iniciales).
     */
    public static function safeInstance(): ?self
    {
        try {
            if (! Schema::hasTable('settings')) {
                return null;
            }

            return static::query()->find(1);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Nombre parametrizado de la academia con fallback seguro.
     */
    public static function schoolName(string $fallback = 'Escuela integral danzas tricolor'): string
    {
        $name = self::safeInstance()?->school_name;

        return filled($name) ? (string) $name : $fallback;
    }

    /**
     * URL pública del logo configurado (para paneles Filament, HTML y correos),
     * con fallback automático al logo institucional por defecto.
     */
    public static function logoUrl(): string
    {
        $logo = self::safeInstance()?->school_logo;

        if (filled($logo) && Storage::disk('public')->exists($logo)) {
            return '/storage/'.ltrim($logo, '/');
        }

        return '/'.self::DEFAULT_LOGO_PUBLIC_PATH;
    }

    /**
     * URL absoluta del logo (ideal para correos electrónicos externos).
     */
    public static function absoluteLogoUrl(): string
    {
        return asset(ltrim(self::logoUrl(), '/'));
    }

    /**
     * Ruta absoluta en sistema de archivos para incrustar el logo en PDFs (DomPDF),
     * o null si ni el logo personalizado ni el fallback existen en disco.
     */
    public static function logoFilePath(): ?string
    {
        $logo = self::safeInstance()?->school_logo;

        if (filled($logo) && Storage::disk('public')->exists($logo)) {
            return Storage::disk('public')->path($logo);
        }

        $fallback = public_path(self::DEFAULT_LOGO_PUBLIC_PATH);

        return file_exists($fallback) ? $fallback : null;
    }
}
