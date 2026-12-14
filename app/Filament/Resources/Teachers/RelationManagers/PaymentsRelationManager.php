<?php

namespace App\Filament\Resources\Teachers\RelationManagers;

use App\Models\TeacherPayment;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'teacherPayments';
    protected static ?string $title = 'Pagos del Docente';
    protected static string|\BackedEnum|null $icon = 'heroicon-o-banknotes';

    public static function getBadge(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->teacherPayments()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getPaymentSchema(): array
    {
        return [
            TextInput::make('period')
                ->label('Período (YYYY-MM)')
                ->default(now()->format('Y-m'))
                ->mask('9999-99')
                ->required(),

            TextInput::make('amount')
                ->label('Monto (USD)')
                ->numeric()
                ->prefix('US$')
                ->minValue(0)
                ->step(0.01)
                ->required(),

            Select::make('status')
                ->label('Estado')
                ->options([
                    'pending' => 'Pendiente',
                    'paid' => 'Pagado',
                ])
                ->default('paid')
                ->live()
                ->required(),

            TextInput::make('method')
                ->label('Medio de Pago')
                ->placeholder('Ej: transferencia, efectivo, Zelle...')
                ->nullable(),

            TextInput::make('reference_number')
                ->label('Referencia')
                ->nullable(),

            DatePicker::make('paid_at')
                ->label('Fecha de Pago')
                ->default(now())
                ->required(),

            Textarea::make('notes')
                ->label('Notas')
                ->rows(2)
                ->nullable(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::getPaymentSchema());
    }

    protected function notifyTeacher(TeacherPayment $payment): void
    {
        $this->getOwnerRecord()->notifyUser('payment', [
            'period' => $payment->period,
            'amount' => $payment->amount,
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(fn (): string => 'Mensualidades pagadas a '.$this->getOwnerRecord()->full_name)
            ->columns([
                TextColumn::make('period')
                    ->label('Período')
                    ->badge()
                    ->weight('bold'),

                TextColumn::make('amount')
                    ->label('Monto')
                    ->money('USD'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'paid' ? 'success' : 'warning')
                    ->formatStateUsing(fn (string $state): string => $state === 'paid' ? 'Pagado' : 'Pendiente'),

                TextColumn::make('paid_at')
                    ->label('Pagado el')
                    ->date('d/m/Y')
                    ->placeholder('—'),

                TextColumn::make('method')
                    ->label('Medio')
                    ->placeholder('—'),

                TextColumn::make('reference_number')
                    ->label('Referencia')
                    ->placeholder('—'),

                TextColumn::make('registrar.name')
                    ->label('Registrado por')
                    ->placeholder('—'),
            ])
            ->defaultSort('period', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->label('Registrar Pago')
                    ->icon('heroicon-o-banknotes')
                    ->form(self::getPaymentSchema())
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['registered_by'] = auth()->id();
                        return $data;
                    })
                    ->after(function (TeacherPayment $record): void {
                        $this->notifyTeacher($record);

                        Notification::make()
                            ->title('Pago registrado')
                            ->body('El docente recibió el aviso por correo y en su campana de notificaciones.')
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Editar')
                    ->after(function (TeacherPayment $record): void {
                        if ($record->status === 'paid') {
                            $this->notifyTeacher($record);
                        }
                    }),

                Action::make('markAsPaid')
                    ->label('Marcar Pagado')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (TeacherPayment $record): bool => $record->status !== 'paid')
                    ->requiresConfirmation()
                    ->action(function (TeacherPayment $record): void {
                        $record->update([
                            'status' => 'paid',
                            'paid_at' => $record->paid_at ?? now()->toDateString(),
                        ]);

                        $this->notifyTeacher($record);

                        Notification::make()
                            ->title('Pago marcado como pagado')
                            ->body('El docente recibió el aviso.')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}