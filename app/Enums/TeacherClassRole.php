<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Rol de un docente dentro de una clase.
 * Máximo 2 docentes por clase: un titular y un acompañante.
 */
enum TeacherClassRole: string implements HasLabel, HasColor
{
    case Main = 'main';
    case Support = 'support';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Main => 'Titular',
            self::Support => 'Acompañante',
        };
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::Main => 'primary',
            self::Support => 'info',
        };
    }
}