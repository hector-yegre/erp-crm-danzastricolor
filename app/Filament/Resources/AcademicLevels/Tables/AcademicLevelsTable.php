<?php

namespace App\Filament\Resources\AcademicLevels\Tables;

use App\Models\AcademicLevel;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AcademicLevelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nivel académico')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('description')
                    ->label('Descripción')
                    ->searchable()
                    ->limit(40),

                TextColumn::make('price')
                    ->label('Mensualidad')
                    ->money('USD')
                    ->placeholder('Sin tarifa')
                    ->sortable(),

                TextColumn::make('is_active')
                    ->label('Estado')
                    ->badge()
                    ->searchable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, AcademicLevel $record) {
                        // Comprueba si el nivel académico tiene estudiantes asociados
                        if ($record->students()->exists()) {
                            Notification::make()
                                ->danger()
                                ->title('No se puede eliminar')
                                ->body('Este nivel académico tiene estudiantes asignados. Reasígnalos antes de eliminarlo.')
                                ->persistent()
                                ->send();

                            // Cancela la acción de borrado antes de ejecutar la SQL
                            $action->halt();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}