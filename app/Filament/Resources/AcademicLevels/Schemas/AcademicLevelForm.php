<?php

namespace App\Filament\Resources\AcademicLevels\Schemas;

use App\Models\AcademicLevel;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AcademicLevelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Información del Nivel Académico')
                    ->description('Gestiona los detalles generales y el orden de precedencia.')
                    ->columnSpanFull() // Fuerza a la sección a tomar el 100% del contenedor padre
                    ->columns([
                        'default' => 1,
                        'sm' => 1,
                        'md' => 12,
                    ])
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre del Nivel Académico')
                            ->placeholder('Ej. Pre-Danza, Nivel I, Avanzado')
                            ->required()
                            ->maxLength(255)
                            ->unique(AcademicLevel::class, 'name', ignoreRecord: true)
                            ->columnSpan([
                                'default' => 1,
                                'md' => 12,
                            ]),

                        TextInput::make('hierarchy')
                            ->label('Nivel de orden jerárquico')
                            ->integer()
                            ->required()
                            ->minValue(1)
                            ->unique(AcademicLevel::class, 'hierarchy', ignoreRecord: true)
                            ->default(function () {
                                return (AcademicLevel::max('hierarchy') ?? 0) + 1;
                            })
                            ->helperText(function () {
                                $next = (AcademicLevel::max('hierarchy') ?? 0) + 1;
                                return "Orden de precedencia (1, 2, 3, 4, 5…). Sugerido automáticamente: {$next}. Puedes definirlo libremente sin repetir.";
                            })
                            ->columnSpan([
                                'default' => 1,
                                'md' => 8,
                            ]),

                        Toggle::make('is_active')
                            ->label('Activa / Disponible')
                            ->default(true)
                            ->inline(false)
                            ->columnSpan([
                                'default' => 1,
                                'md' => 4,
                            ]),

                        Textarea::make('description')
                            ->label('Descripción / Ubicación')
                            ->placeholder('Detalles o notas sobre el nivel...')
                            ->rows(3)
                            ->columnSpan([
                                'default' => 1,
                                'md' => 12,
                            ]),
                    ]),
            ]);
    }
}