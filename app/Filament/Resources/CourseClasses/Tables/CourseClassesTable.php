<?php

namespace App\Filament\Resources\CourseClasses\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CourseClassesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->contentGrid([
                'default' => 1,
                'md' => 2,
                'xl' => 3,
            ])
            ->columns([
                Stack::make([
                    // Cabecera: Nombre de la Formación y Estado Activo/Inactivo
                    Split::make([
                        TextColumn::make('name')
                            ->label('Nombre')
                            ->searchable()
                            ->weight(FontWeight::Bold)
                            ->color('primary')
                            ->size('lg')
                            ->grow(),

                        IconColumn::make('is_active')
                            ->label('Estado')
                            ->boolean()
                            ->trueIcon('heroicon-o-check-circle')
                            ->falseIcon('heroicon-o-x-circle')
                            ->trueColor('success')
                            ->falseColor('danger')
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center pb-2 border-b border-gray-100 dark:border-gray-800']),

                    // Badge de Tipo (Recurrente / Temporal)
                    Split::make([
                        TextColumn::make('type')
                            ->badge()
                            ->color(fn (?string $state): string => match ($state) {
                                'recurrent' => 'primary',
                                'temporary' => 'warning',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (?string $state) => match ($state) {
                                'recurrent' => 'Recurrente',
                                'temporary' => 'Temporal',
                                default => $state ?? 'S/I',
                            })
                            ->grow(false),

                        TextColumn::make('extra_cost_amount')
                            ->label('Costo adicional')
                            ->money('USD')
                            ->badge()
                            ->color('danger')
                            ->grow(false)
                            ->visible(fn ($record = null): bool => $record !== null && (bool) $record->has_extra_cost && $record->type === 'temporary'),
                    ]),

                    // Ubicación / Sede
                    TextColumn::make('location')
                        ->label('Ubicación')
                        ->icon('heroicon-m-map-pin')
                        ->color('gray')
                        ->size('sm')
                        ->formatStateUsing(fn ($state) => $state ?: 'Sin ubicación asignada'),

                    // Fecha de Inicio (Solo visible si existe)
                    TextColumn::make('start_date')
                        ->icon('heroicon-m-calendar')
                        ->prefix('Inicio: ')
                        ->date('d/m/Y')
                        ->color('gray')
                        ->size('xs')
                        ->visible(fn ($record) => ! empty($record?->start_date)),
                ])
                ->space(2)
                ->extraAttributes([
                    'class' => 'p-4 my-1 bg-white dark:bg-gray-900 rounded-xl shadow-sm border-l-4 border-info-500 hover:shadow-md transition-all',
                ]),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver / Alumnos'),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}