<?php

namespace App\Filament\Resources\Representatives\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RepresentativesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                Split::make([
                    // 1. Nombre Completo
                    TextColumn::make('first_name')
                        ->label('Nombres')
                        ->formatStateUsing(fn ($record) => $record->first_name . ' ' . $record->last_name)
                        ->searchable(['first_name', 'last_name'])
                        ->sortable()
                        ->weight('bold')
                        ->grow(), // Empuja el resto de elementos distribuyendo el espacio libre

                    // 2. Cédula
                    TextColumn::make('id_document')
                        ->label('Cédula / Pasaporte')
                        ->icon('heroicon-m-identification')
                        ->prefix('CI: ')
                        ->searchable()
                        ->sortable()
                        ->grow(),

                    // 3. Teléfono y Correo agrupados
                    Stack::make([
                        TextColumn::make('phone')
                            ->label('Teléfono')
                            ->icon('heroicon-m-phone')
                            ->formatStateUsing(fn ($state, $record): string => $record->secondary_phone
                                ? "{$state} / {$record->secondary_phone}"
                                : (string) $state)
                            ->searchable(['phone', 'secondary_phone']),

                        TextColumn::make('email')
                            ->label('Correo Electrónico')
                            ->icon('heroicon-m-envelope')
                            ->searchable()
                            ->placeholder('Sin correo'),
                    ])
                    ->space(1)
                    ->grow(),

                    // 4. Conteo de Alumnos
                    TextColumn::make('students_count')
                        ->label('Alumnos Asignados')
                        ->counts('students')
                        ->badge()
                        ->color(fn (int $state): string => $state > 0 ? 'info' : 'gray')
                        ->icon('heroicon-m-academic-cap')
                        ->formatStateUsing(fn (int $state): string => $state === 1 ? '1 Alumno' : "{$state} Alumnos")
                        ->grow(false),
                ])
                ->from('md')
                ->extraAttributes(['class' => 'items-center']), // Centra verticalmente todos los componentes en la fila (flex items-center)
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}