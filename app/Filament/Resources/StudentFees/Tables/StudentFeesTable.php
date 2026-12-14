<?php

namespace App\Filament\Resources\StudentFees\Tables;

use App\Enums\FeeStatus;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\StudentFee;
use App\Services\PaymentReminderService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class StudentFeesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['student', 'payments']))
            ->columns([
                TextColumn::make('student.first_name')
                    ->label('Estudiante')
                    ->formatStateUsing(fn ($record): string => $record->student?->full_name ?? 'Estudiante eliminado')
                    ->searchable(query: fn ($query, string $search) => $query->whereHas(
                        'student',
                        fn ($sq) => $sq->where(fn ($wq) => $wq
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")),
                    ))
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

                TextColumn::make('recargo')
                    ->label('Recargo')
                    ->color(fn (?StudentFee $record = null): string => ($record?->surchargeAmount() ?? 0) > 0 ? 'danger' : 'gray')
                    ->state(fn (?StudentFee $record = null): ?string => ($record?->surchargeAmount() ?? 0) > 0
                        ? '$'.number_format($record->surchargeAmount(), 2)
                        : null)
                    ->placeholder('—'),

                TextColumn::make('remaining_balance')
                    ->label('Saldo Pendiente')
                    ->color(fn (?StudentFee $record = null): string => ($record?->remainingBalance() ?? 0) > 0 ? 'primary' : 'success')
                    ->state(fn (?StudentFee $record = null): string => $record?->exonerated
                        ? 'Exonerada'
                        : '$'.number_format($record?->remainingBalance() ?? 0.0, 2)),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (?StudentFee $record = null): ?string => $record?->exonerated
                        ? 'success'
                        : (FeeStatus::tryFrom($record?->status ?? '')?->getColor() ?? 'gray'))
                    ->icon(fn (?StudentFee $record = null): ?string => $record?->exonerated ? 'heroicon-m-academic-cap' : null)
                    ->formatStateUsing(fn (?StudentFee $record = null): string => $record?->exonerated
                        ? 'Exonerada'
                        : (FeeStatus::tryFrom($record?->status ?? '')?->getLabel() ?? ($record?->status ?? '—'))),

                TextColumn::make('last_reminder_sent_at')
                    ->label('Último recordatorio')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Nunca')
                    ->toggleable(),

                TextColumn::make('exoneration_reason')
                    ->label('Motivo de la Beca')
                    ->limit(40)
                    ->tooltip(fn ($state) => $state)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(collect(FeeStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->getLabel()])),

                SelectFilter::make('period')
                    ->label('Período')
                    ->options(fn (): array => StudentFee::query()
                        ->select('period')
                        ->distinct()
                        ->orderByDesc('period')
                        ->pluck('period', 'period')
                        ->all()),

                TernaryFilter::make('exonerated')
                    ->label('Exoneración / Beca')
                    ->trueLabel('Solo exoneradas')
                    ->falseLabel('Solo cobrables'),
            ])
            ->recordActions([
                ViewAction::make(),

                Action::make('registerCashPayment')
                    ->label('Registrar Pago en Caja')
                    ->icon('heroicon-m-banknotes')
                    ->color('success')
                    ->visible(fn (StudentFee $record): bool => (bool) auth()->user()?->isStaff()
                        && ! $record->exonerated
                        && $record->status !== FeeStatus::Paid->value
                        && $record->student !== null)
                    ->url(fn (StudentFee $record): string => PaymentResource::getUrl('create', [
                        'student_id' => $record->student_id,
                        'student_fee_id' => $record->id,
                    ])),

                Action::make('sendReminder')
                    ->label('Enviar Recordatorio')
                    ->icon('heroicon-m-bell-alert')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Enviar recordatorio de pago')
                    ->modalDescription(fn (StudentFee $record): string => $record->last_reminder_sent_at?->isToday()
                        ? 'Ya se envió un recordatorio hoy para esta cuota. ¿Deseas reenviarlo de todas formas?'
                        : 'Se enviará un correo y notificación en el portal con el saldo pendiente actual.')
                    ->visible(fn (StudentFee $record): bool => (bool) auth()->user()?->isStaff()
                        && ! $record->exonerated
                        && $record->status !== FeeStatus::Paid->value
                        && $record->student !== null)
                    ->action(function (StudentFee $record): void {
                        $sent = PaymentReminderService::sendFeeReminder($record, force: true);

                        if ($sent) {
                            Notification::make()
                                ->success()
                                ->title('Recordatorio enviado')
                                ->body("Se notificó el saldo pendiente de {$record->student->full_name} ({$record->period}).")
                                ->send();
                        } else {
                            Notification::make()
                                ->warning()
                                ->title('No se pudo enviar')
                                ->body('El estudiante o su representante no tienen cuenta ni correo registrado para notificar.')
                                ->send();
                        }
                    }),

                EditAction::make()
                    ->visible(fn (): bool => (bool) auth()->user()?->isStaff()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('sendBulkReminders')
                        ->label('Enviar Recordatorios')
                        ->icon('heroicon-o-bell-alert')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Enviar recordatorios en lote')
                        ->modalDescription('Se enviará recordatorio a todas las cuotas seleccionadas que estén pendientes, abonadas o vencidas (omitiendo las ya notificadas hoy y las exoneradas/pagadas).')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $sent = 0;
                            $skipped = 0;

                            foreach ($records as $fee) {
                                if ($fee instanceof StudentFee && PaymentReminderService::sendFeeReminder($fee, force: false)) {
                                    $sent++;
                                } else {
                                    $skipped++;
                                }
                            }

                            Notification::make()
                                ->title('Recordatorios procesados')
                                ->body("Enviados: {$sent} · Omitidos (ya notificados hoy, pagados, exonerados o sin correo): {$skipped}.")
                                ->color($sent > 0 ? 'success' : 'warning')
                                ->send();
                        }),
                ]),
            ]);
    }
}
