<?php

namespace App\Filament\Portal\Widgets;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Widget del portal con los pagos pendientes por "costo adicional de clase
 * eventual". El representante/estudiante ve el cargo generado al inscribirse,
 * sube su comprobante (el pago queda en aprobación) o cancela el cargo.
 */
class MyClassPaymentsTable extends TableWidget
{
    protected static ?int $sort = 4;

    public function table(Table $table): Table
    {
        $ids = auth()->user()->getAccessibleStudentIds();

        return $table
            ->heading('Pagos por costo adicional de clases')
            ->query(fn (): Builder => Payment::query()
                ->whereIn('student_id', $ids)
                ->where('status', PaymentStatus::Pending->value)
                ->whereHas('courseClassEnrollments')
                ->with(['student', 'courseClassEnrollments.courseClass'])
                ->orderByDesc('created_at'))
            ->columns([
                TextColumn::make('student.first_name')
                    ->label('Estudiante')
                    ->formatStateUsing(fn (Payment $record): string => $record->student ? "{$record->student->first_name} {$record->student->last_name}" : '—')
                    ->visible(fn (): bool => count($ids) > 1),

                TextColumn::make('concept')
                    ->label('Concepto')
                    ->weight(FontWeight::Bold),

                TextColumn::make('amount_in_usd')
                    ->label('Monto (USD)')
                    ->money('USD'),

                TextColumn::make('created_at')
                    ->label('Generado')
                    ->date('d/m/Y'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PaymentStatus::tryFrom($state)?->getLabel() ?? $state),
            ])
            ->recordActions([
                $this->submitProofAction(),
            ]);
    }

    /**
     * El representante/estudiante sube el comprobante del costo adicional; el
     * pago ya existe (auto-generado) y solo se completa con los datos del
     * depósito para quedar en revisión del personal.
     */
    private function submitProofAction(): Action
    {
        $user = auth()->user();

        return Action::make('submitClassProof')
            ->label('Subir Comprobante')
            ->icon('heroicon-m-arrow-up-tray')
            ->color('primary')
            ->button()
            ->modalHeading('Pagar costo adicional de la clase')
            ->visible(fn (Payment $record): bool => $record->status === PaymentStatus::Pending->value
                && $user->ownsStudent((int) $record->student_id))
            ->form(fn (Payment $record): array => $this->proofFormSchema((float) $record->amount_in_usd))
            ->action(function (array $data, Payment $record) use ($user): void {
                if (! $user->ownsStudent((int) $record->student_id)) {
                    abort(403);
                }

                if ($record->status !== PaymentStatus::Pending->value) {
                    abort(422, 'Este cargo ya no está disponible para pago.');
                }

                $currency = $data['currency'];
                $exchangeRate = $currency === 'VES'
                    ? max(0.0001, (float) ($data['exchange_rate'] ?? 1))
                    : 1;

                $baseUsd = (float) $record->amount_in_usd;

                $record->update([
                    'payment_method' => $data['payment_method'],
                    'amount' => $currency === 'VES' ? round($baseUsd * $exchangeRate, 2) : round($baseUsd, 2),
                    'currency' => $currency,
                    'exchange_rate' => $exchangeRate,
                    'amount_in_usd' => round($baseUsd, 2),
                    'reference_number' => $data['reference_number'] ?? null,
                    'receipt_path' => $data['receipt_path'],
                ]);

                self::notifyStaffOfProof($record);

                Notification::make()
                    ->success()
                    ->title('Comprobante enviado')
                    ->body('El personal de la academia lo revisará y aprobará en breve.')
                    ->send();
            });
    }

    /** @param  float  $baseUsd  Monto base fijo del costo (USD). */
    private function proofFormSchema(float $baseUsd): array
    {
        return [
            Select::make('payment_method')
                ->label('Método de pago')
                ->options(fn () => \App\Models\PaymentChannel::formOptions())
                ->searchable()
                ->live()
                ->required(),

            Placeholder::make('payment_channel_details')
                ->label('Datos para realizar el pago')
                ->content(fn ($get): ?\Illuminate\Support\HtmlString => \App\Models\PaymentChannel::paymentDetailsHtml($get('payment_method')))
                ->visible(fn ($get): bool => filled($get('payment_method')))
                ->columnSpanFull(),

            Select::make('currency')
                ->label('Moneda')
                ->options(['VES' => 'Bolívares (VES)', 'USD' => 'Dólares (USD)'])
                ->default('VES')
                ->live()
                ->required(),

            TextInput::make('exchange_rate')
                ->label('Tasa BCV del día')
                ->numeric()
                ->default(fn () => \App\Models\Settings::instance()->default_exchange_rate)
                ->minValue(0.0001)
                ->visible(fn ($get): bool => $get('currency') === 'VES')
                ->required(fn ($get): bool => $get('currency') === 'VES'),

            Placeholder::make('equivale')
                ->label('Monto a pagar')
                ->content(fn ($get): string => $baseUsd > 0
                    ? '$ '.number_format($baseUsd, 2).' USD'
                        .($get('currency') === 'VES'
                            ? ' = Bs '.number_format(round($baseUsd * max(0.0001, (float) ($get('exchange_rate') ?: 1)), 2), 2)
                            : '')
                    : '$ 0.00'),

            TextInput::make('reference_number')
                ->label('Referencia / Hash')
                ->maxLength(255)
                ->placeholder('N° de transferencia, Pago Móvil, Zelle, etc.'),

            FileUpload::make('receipt_path')
                ->label('Comprobante (foto, capture o PDF)')
                ->disk('public')
                ->directory('payment-receipts')
                ->maxSize(4096)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                ->validationMessages([
                    'mimetypes' => 'El comprobante debe ser JPG, PNG, WEBP o PDF.',
                ])
                ->required()
                ->columnSpanFull(),
        ];
    }

    private static function notifyStaffOfProof(Payment $payment): void
    {
        $staff = \App\Models\User::query()
            ->where(function ($query) {
                $query->whereIn('role', \App\Suport\Roles::adminPanelRoleValues())
                    ->orWhereHas('roles', fn ($r) => $r->whereIn('name', \App\Suport\Roles::adminPanelRoleValues()));
            })
            ->get();

        $studentName = $payment->student ? "{$payment->student->first_name} {$payment->student->last_name}" : 'Estudiante';

        Notification::make()
            ->warning()
            ->icon('heroicon-m-banknotes')
            ->title('Nuevo comprobante de pago')
            ->body("{$studentName} · {$payment->concept} · \$ ".number_format((float) $payment->amount_in_usd, 2).' USD · espera aprobación.')
            ->actions([
                \Filament\Actions\Action::make('revisar')
                    ->label('Revisar pagos')
                    ->url('/admin/payments')
                    ->button(),
            ])
            ->sendToDatabase($staff);
    }
}