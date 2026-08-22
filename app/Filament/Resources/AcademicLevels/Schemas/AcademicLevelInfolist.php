<?php

namespace App\Filament\Resources\AcademicLevels\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class AcademicLevelInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name')
                    ->label('Nivel académico'),

                TextEntry::make('description')
                    ->label('Descripción / Ubicación')
                    ->placeholder('—'),

                TextEntry::make('price')
                    ->label('Mensualidad')
                    ->money('USD')
                    ->placeholder('Sin tarifa'),

                TextEntry::make('is_active')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Activo' : 'Inactivo')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
            ]);
    }
}
