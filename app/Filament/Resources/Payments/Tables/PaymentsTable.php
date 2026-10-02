<?php

namespace App\Filament\Resources\Payments\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.first_name')
                    ->label('Estudiante')
                    ->formatStateUsing(fn ($state, $record) => $record->student ? "{$record->student->first_name} {$record->student->last_name}" : 'N/A')
                    ->searchable(['student.first_name', 'student.last_name'])
                    ->sortable(),

                TextColumn::make('payment_method')
                    ->label('Método')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pago_movil' => 'Pago Móvil',
                        'transferencia_bs' => 'Transf. Bs',
                        'efectivo_bs' => 'Efectivo Bs',
                        'efectivo_usd' => 'Efectivo USD',
                        'zelle' => 'Zelle',
                        'binance' => 'Binance',
                        'punto_de_venta' => 'Punto de Venta',
                        default => $state,
                    }),

                TextColumn::make('amount')
                    ->label('Monto Pagado')
                    ->numeric(decimalPlaces: 2)
                    ->sortable(),

                TextColumn::make('currency')
                    ->label('Moneda')
                    ->badge(),

                TextColumn::make('amount_in_usd')
                    ->label('Equiv. USD')
                    ->money('USD')
                    ->sortable(),

                TextColumn::make('reference_number')
                    ->label('Referencia')
                    ->searchable()
                    ->placeholder('N/A'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'approved' => 'Aprobado',
                        'pending' => 'Pendiente',
                        'rejected' => 'Rechazado',
                        default => $state,
                    }),

                TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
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