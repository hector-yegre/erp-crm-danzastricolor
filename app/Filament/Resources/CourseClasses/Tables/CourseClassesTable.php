<?php

namespace App\Filament\Resources\CourseClasses\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Table;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\BadgeColumn; // O TextColumn con ->badge()
use Filament\Resources\Resource;

class CourseClassesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                //
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->weight('bold'),

                BadgeColumn::make('type')
                    ->label('Tipo')
                    ->colors([
                        'primary' => 'recurrent',
                        'warning' => 'temporary',
                    ])
                    ->formatStateUsing(fn ($state) => $state === 'recurrent' ? 'Recurrente' : 'Temporal'),

                TextColumn::make('location')
                    ->label('Ubicación'),

                // Aquí formateamos el JSON del horario para que se vea legible
               /*  TextColumn::make('schedule')
                    ->label('Horarios')
                    ->formatStateUsing(function ($state) {
                        if (empty($state)) return 'N/A';
                        
                        // Recorremos el array guardado en el JSON
                        $output = '';
                        foreach ($state as $item) {
                            $output .= "{$item['day']}: {$item['start_time']} - {$item['end_time']}<br>";
                        }
                        return $output;
                    })
                    ->html(), // Habilitamos HTML para los <br>
 */             
                IconColumn::make('is_active')
    ->label('Estado')
    ->boolean() // Muestra un check verde si es true y una X roja si es false
    ->trueIcon('heroicon-o-check-circle')
    ->falseIcon('heroicon-o-x-circle')
    ->trueColor('success')
    ->falseColor('danger'),
                TextColumn::make('start_date')
                    ->label('Inicio')
                    ->date('d/m/Y')
                    ->sortable(),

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
