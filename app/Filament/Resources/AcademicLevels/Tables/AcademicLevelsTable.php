<?php

namespace App\Filament\Resources\AcademicLevels\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Table;

use Filament\Tables\Columns\TextColumn;

class AcademicLevelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                //
               TextColumn::make('name')
                    ->label('Nivel academico')
                    ->searchable(['name'])
                    ->sortable(['name']),
                TextColumn::make('description')
                    ->label('Descripcion')
                     ->searchable(['name']),
                TextColumn::make('capacity')
                    ->label('Capacidad maxima')
                    ->badge(),
                TextColumn::make('is_active')
                    ->label('Estado')
                    ->badge()
                    ->searchable(['is_Active'])
             ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
