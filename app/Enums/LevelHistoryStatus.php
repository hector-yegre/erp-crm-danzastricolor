<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LevelHistoryStatus: string implements HasLabel, HasColor
{
    case Active = 'active';
    case Promoted = 'promoted';
    case Completed = 'completed';
    case Dropped = 'dropped';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Promoted => 'Promovido',
            self::Completed => 'Completado',
            self::Dropped => 'Retirado',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Active => 'success',
            self::Promoted => 'info',
            self::Completed => 'gray',
            self::Dropped => 'danger',
        };
    }
}
