<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum FeeStatus: string implements HasLabel, HasColor
{
    case Pending = 'pending';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Overdue = 'overdue';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::PartiallyPaid => 'Abonado',
            self::Paid => 'Pagado',
            self::Overdue => 'Vencido',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Pending => 'warning',
            self::PartiallyPaid => 'info',
            self::Paid => 'success',
            self::Overdue => 'danger',
        };
    }

    /**
     * Estados que aún implican deuda pendiente de cobro.
     *
     * @return array<int, string>
     */
    public static function owingValues(): array
    {
        return [self::Pending->value, self::PartiallyPaid->value];
    }
}
