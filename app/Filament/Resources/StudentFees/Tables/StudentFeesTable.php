<?php

namespace App\Filament\Resources\StudentFees\Tables;

use App\Enums\FeeStatus;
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
                    ->color(fn (string $state): string => FeeStatus::tryFrom($state)?->getColor() ?? 'gray')
                    ->formatStateUsing(fn (string $state): string => FeeStatus::tryFrom($state)?->getLabel() ?? $state),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(collect(FeeStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->getLabel()])),
            ])
           ->actions([
    ViewAction::make(),

    Action::make('approvePayment')
        ->label('Aprobar Pago')
        ->icon('heroicon-m-check-circle')
        ->color('success')
        ->requiresConfirmation()
        ->visible(fn (StudentFee $record) => in_array(auth()->user()->role, ['root', 'admin']) && $record->status !== 'paid')
        ->action(fn (StudentFee $record) => $record->update(['status' => 'paid'])),

    EditAction::make()
        ->visible(fn () => in_array(auth()->user()->role, ['root', 'admin', 'staff'])),
]);
    }
}
