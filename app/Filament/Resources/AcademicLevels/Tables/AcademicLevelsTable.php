<?php

namespace App\Filament\Resources\AcademicLevels\Tables;

use App\Models\AcademicLevel;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AcademicLevelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // 1. Grid adaptativo: 1 tarjeta en móvil, 2 en pantallas medianas y 3 en desktop
            ->contentGrid([
                'default' => 1,
                'md' => 2,
                'xl' => 3,
            ])
            // 2. Orden por defalut siguiendo la jerarquía del catálogo
            ->defaultSort('hierarchy', 'asc')
            // 3. Maquetación interna de cada tarjeta
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('name')
                            ->label('Nivel académico')
                            ->searchable()
                            ->sortable()
                            ->weight('bold')
                            ->size('lg'),

                        IconColumn::make('is_active')
                            ->label('Estado')
                            ->boolean()
                            ->trueIcon('heroicon-o-check-circle')
                            ->falseIcon('heroicon-o-x-circle')
                            ->trueColor('success')
                            ->falseColor('danger')
                            ->grow(false),
                    ]),

                    TextColumn::make('hierarchy')
                        ->label('Nivel / Orden')
                        ->badge()
                        ->color('primary')
                        ->sortable()
                        ->formatStateUsing(fn ($state): string => filled($state) ? "Nivel {$state}" : 'Sin orden')
                        ->placeholder('Sin orden'),

                    TextColumn::make('description')
                        ->label('Descripción')
                        ->searchable()
                        ->limit(60)
                        ->color('gray')
                        ->size('sm'),
                ])->space(3),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, AcademicLevel $record) {
                        if ($record->students()->exists()) {
                            Notification::make()
                                ->danger()
                                ->title('No se puede eliminar')
                                ->body('Este nivel académico tiene estudiantes asignados. Reasígnalos antes de eliminarlo.')
                                ->persistent()
                                ->send();

                            $action->halt();
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, $records) {
                            $blocked = collect($records)->first(
                                fn (AcademicLevel $level): bool => $level->students()->exists()
                            );

                            if ($blocked) {
                                Notification::make()
                                    ->danger()
                                    ->title('No se puede eliminar')
                                    ->body('Alguno de los niveles seleccionados tiene estudiantes asignados. Reasígnalos antes de eliminarlo.')
                                    ->persistent()
                                    ->send();

                                $action->halt();
                            }
                        }),
                ]),
            ]);
    }
}