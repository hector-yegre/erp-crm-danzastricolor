<?php

namespace App\Filament\Resources\Students\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('representative.first_name')
                    ->label('Representante')
                    ->formatStateUsing(fn ($state, $record) => $record->representative ? $record->representative->first_name . ' ' . $record->representative->last_name : 'N/A' )
                    ->badge()
                    ->searchable(['representative.first_name', 'representative.last_name'])
                    ->sortable(['representative.first_name']),

                TextColumn::make('first_name')
                    ->searchable(),

                TextColumn::make('last_name')
                    ->searchable(),

                TextColumn::make('id_document')
                    ->label('Cedula / Pasaporte')
                    ->searchable()
                    ->placeholder('N/A'),

                TextColumn::make('email')
                    ->label('Correo Electrónico')
                    ->placeholder('N/A')
                    ->searchable(),

                TextColumn::make('phone')
                    ->label('Teléfono')
                    ->placeholder('N/A')
                    ->searchable(),

                TextColumn::make('birth_date')
                    ->label('F. Nacimiento')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('payment_due_day')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color( fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'danger',
                        'suspended' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Activo',
                        'inactive' => 'Inactivo',
                        'suspended' => 'Suspendido',
                        default => $state,
                    })
                    ->searchable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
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
