<?php

namespace App\Filament\Resources\AcademicLevels\Schemas;

use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
//compoentens
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;



class AcademicLevelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre del Nivel Académico')
                    ->required()
                    ->maxLength(255),

                TextInput::make('capacity')
                    ->label('Capacidad (Estudiantes)')
                    ->numeric()
                    ->minValue(1)
                    ->required(),

                Toggle::make('is_active')
                    ->label('Activa / Disponible')
                    ->default(true),

                Textarea::make('description')
                    ->label('Descripción / Ubicación')
                    ->columnSpanFull(),
            ]);
    }
}
