<?php

namespace App\Filament\Resources\Payments\Tables;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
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
                    ->formatStateUsing(fn (string $state): string => PaymentMethod::tryFrom($state)?->getLabel() ?? $state),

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
                    ->color(fn (string $state): string => PaymentStatus::tryFrom($state)?->getColor() ?? 'gray')
                    ->formatStateUsing(fn (string $state): string => PaymentStatus::tryFrom($state)?->getLabel() ?? $state),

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

                Action::make('approvePayment')
                    ->label('Aprobar')
                    ->icon('heroicon-m-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('El pago quedará aprobado y la cuota vinculada se actualizará automáticamente.')
                    ->visible(fn (Payment $record): bool => $record->status === PaymentStatus::Pending->value
                        && auth()->user()->isStaff()
                        && in_array(auth()->user()->role, ['root', 'admin', 'secretary']))
                    ->action(function (Payment $record): void {
                        // El hook saved dispara PaymentApproved y reconcilia la cuota.
                        $record->update([
                            'status' => PaymentStatus::Approved->value,
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                        ]);

                        Notification::make()
                            ->success()
                            ->title('Pago aprobado')
                            ->send();
                    }),

                Action::make('rejectPayment')
                    ->label('Rechazar')
                    ->icon('heroicon-m-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (Payment $record): bool => $record->status === PaymentStatus::Pending->value
                        && auth()->user()->isStaff()
                        && in_array(auth()->user()->role, ['root', 'admin', 'secretary']))
                    ->form([
                        Textarea::make('reason')
                            ->label('Motivo del rechazo')
                            ->required()
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])
                    ->action(function (Payment $record, array $data): void {
                        $record->update([
                            'status' => PaymentStatus::Rejected->value,
                            'rejection_reason' => $data['reason'],
                        ]);

                        Notification::make()
                            ->warning()
                            ->title('Pago rechazado')
                            ->send();
                    }),

                Action::make('downloadReceipt')
                    ->label('Recibo PDF')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn (Payment $record): bool => $record->status === PaymentStatus::Approved->value)
                    ->action(fn (Payment $record) => \Barryvdh\DomPDF\Facade\Pdf::loadView(
                        'pdf.payment-receipt',
                        ['payment' => $record->load(['student', 'studentFee'])],
                    )->download("recibo-{$record->id}.pdf")),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}