<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentChannelCategory: string implements HasLabel, HasColor
{
    case Bank = 'bank';
    case MobilePayment = 'mobile_payment';
    case UsdWallet = 'usd_wallet';
    case Cash = 'cash';
    case Other = 'other';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Bank => 'Cuenta Bancaria',
            self::MobilePayment => 'Pago Móvil',
            self::UsdWallet => 'Billetera / Monedero (Zelle, PayPal, USDT)',
            self::Cash => 'Efectivo',
            self::Other => 'Otro',
        };
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::Bank => 'primary',
            self::MobilePayment => 'info',
            self::UsdWallet => 'success',
            self::Cash => 'warning',
            self::Other => 'gray',
        };
    }
}