<?php

namespace App\Filament\Resources\CourseClasses\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CourseClassInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Detalles de la Formación Académica')
                    ->columnSpanFull()
                    ->columns([
                        'default' => 1,
                        'md' => 12,
                    ])
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nombre del Curso / Clase')
                            ->weight('bold')
                            ->size('lg')
                            ->columnSpan([
                                'default' => 1,
                                'md' => 12,
                            ]),

                        TextEntry::make('type')
                            ->label('Tipo de Clase')
                            ->badge()
                            ->formatStateUsing(fn ($state) => $state === 'recurrent' ? 'Recurrente' : 'Temporal')
                            ->color(fn ($state) => $state === 'recurrent' ? 'info' : 'warning')
                            ->columnSpan([
                                'default' => 1,
                                'md' => 4,
                            ]),

                        TextEntry::make('extra_cost_amount')
                            ->label('Costo adicional por estudiante')
                            ->money('USD')
                            ->badge()
                            ->color('warning')
                            ->columnSpan([
                                'default' => 1,
                                'md' => 4,
                            ])
                            ->visible(fn ($record): bool => (bool) $record->has_extra_cost && $record->type === 'temporary'),

                        TextEntry::make('extra_cost_label')
                            ->label('Concepto del costo')
                            ->placeholder('Sin concepto')
                            ->columnSpan([
                                'default' => 1,
                                'md' => 4,
                            ])
                            ->visible(fn ($record): bool => (bool) $record->has_extra_cost && $record->type === 'temporary'),

                        TextEntry::make('capacity')
                            ->label('Capacidad de Alumnos')
                            ->suffix(' estudiantes')
                            ->columnSpan([
                                'default' => 1,
                                'md' => 4,
                            ]),

                        IconEntry::make('is_active')
                            ->label('Estado')
                            ->boolean()
                            ->trueIcon('heroicon-o-check-circle')
                            ->falseIcon('heroicon-o-x-circle')
                            ->trueColor('success')
                            ->falseColor('danger')
                            ->columnSpan([
                                'default' => 1,
                                'md' => 4,
                            ]),

                        TextEntry::make('location')
                            ->label('Ubicación / Salón')
                            ->placeholder('No asignada')
                            ->icon('heroicon-m-map-pin')
                            ->columnSpan([
                                'default' => 1,
                                'md' => 12,
                            ]),

                        TextEntry::make('description')
                            ->label('Notas Adicionales')
                            ->placeholder('Sin descripción previa.')
                            ->columnSpan([
                                'default' => 1,
                                'md' => 12,
                            ]),
                    ]),
            ]);
    }
}