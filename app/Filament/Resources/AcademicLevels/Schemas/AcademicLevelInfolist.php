<?php

namespace App\Filament\Resources\AcademicLevels\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AcademicLevelInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detalles del Nivel Académico')
                    ->description('Información sobre la sede, costo mensual y estado actual.')
                    ->icon('heroicon-o-academic-cap')
                    ->columnSpanFull() // <--- Hace que la tarjeta ocupe el 100% del ancho
                    ->columns([
                        'default' => 1, // 1 columna en móviles / PWA
                        'sm' => 2,      // 2 columnas en pantallas medianas
                        'lg' => 4,      // 4 columnas en pantalla completa de escritorio
                    ])
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nivel académico')
                            ->weight('bold'),

                        TextEntry::make('hierarchy')
                            ->label('Nivel / Orden jerárquico')
                            ->formatStateUsing(fn ($state): string => filled($state) ? "Nivel {$state}" : 'Sin asignar')
                            ->badge()
                            ->color('primary'),

                        TextEntry::make('description')
                            ->label('Descripción / Ubicación')
                            ->placeholder('—'),

                        TextEntry::make('is_active')
                            ->label('Estado')
                            ->badge()
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Activo' : 'Inactivo')
                            ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                    ]),
            ]);
    }
}