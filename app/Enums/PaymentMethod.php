<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel
{
    case PagoMovil = 'pago_movil';
    case TransferenciaBs = 'transferencia_bs';
    case EfectivoBs = 'efectivo_bs';
    case EfectivoUsd = 'efectivo_usd';
    case Zelle = 'zelle';
    case Binance = 'binance';
    case PuntoDeVenta = 'punto_de_venta';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::PagoMovil => 'Pago Móvil',
            self::TransferenciaBs => 'Transferencia Bs.',
            self::EfectivoBs => 'Efectivo Bs.',
            self::EfectivoUsd => 'Efectivo USD',
            self::Zelle => 'Zelle',
            self::Binance => 'Binance (USDT)',
            self::PuntoDeVenta => 'Punto de Venta',
        };
    }
}
