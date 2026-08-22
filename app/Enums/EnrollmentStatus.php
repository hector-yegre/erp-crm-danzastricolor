<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EnrollmentStatus: string implements HasLabel, HasColor
{
    case Active = 'active';
    case Transferred = 'transferred';
    case Finished = 'finished';
    case Dropped = 'dropped';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Transferred => 'Transferido',
            self::Finished => 'Finalizado',
            self::Dropped => 'Retirado',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Active => 'success',
            self::Transferred => 'warning',
            self::Finished => 'gray',
            self::Dropped => 'danger',
        };
    }
}
