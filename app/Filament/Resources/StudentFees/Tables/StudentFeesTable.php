<?php

namespace App\Filament\Resources\StudentFees\Tables;

use App\Models\StudentFee;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StudentFeesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.first_name')
                    ->label('Estudiante')
                    ->formatStateUsing(fn ($record) => "{$record->student->first_name} {$record->student->last_name}")
                    ->searchable()
                    ->sortable(),

                TextColumn::make('period')
                    ->label('Período')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('amount')
                    ->label('Monto')
                    ->money('USD')
                    ->sortable(),

                TextColumn::make('due_date')
                    ->label('Fecha Límite')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success',
                        'partially_paid' => 'warning',
                        'pending' => 'info',
                        'overdue' => 'danger',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'paid' => 'Pagado',
                        'partially_paid' => 'Abonado',
                        'pending' => 'Pendiente',
                        'overdue' => 'Vencido',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options([
                        'pending' => 'Pendiente',
                        'partially_paid' => 'Abonado',
                        'paid' => 'Pagado',
                        'overdue' => 'Vencido',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),

                // Acción para que el Administrador apruebe rápidamente un pago pendiente
                Action::make('approvePayment')
                    ->label('Aprobar Pago')
                    ->icon('heroicon-m-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (StudentFee $record) => auth()->user()->hasRole(['root', 'admin']) && $record->status !== 'paid')
                    ->action(fn (StudentFee $record) => $record->update(['status' => 'paid'])),

                EditAction::make()
                    ->visible(fn () => auth()->user()->hasRole(['root', 'admin', 'staff'])),
            ]);
    }
}