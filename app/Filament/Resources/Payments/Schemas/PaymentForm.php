<?php

namespace App\Filament\Resources\Payments\Schemas;

use App\Enums\FeeStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\StudentFee;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class PaymentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('student_id')
                    ->label('Estudiante')
                    ->relationship('student', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name} (C.I: " . ($record->id_document ?? 'Sin CI') . ")")
                    ->searchable(['first_name', 'last_name', 'id_document'])
                    ->preload()
                    ->live()
                    ->required(),

                Select::make('student_fee_id')
                    ->label('Cuota a Pagar (Opcional)')
                    ->options(function (?Payment $record, $get): array {
                        $studentId = $get('student_id') ?? $record?->student_id;

                        if (! $studentId) {
                            return [];
                        }

                        return StudentFee::query()
                            ->where('student_id', $studentId)
                            ->whereNot('status', FeeStatus::Paid->value)
                            ->orderBy('period')
                            ->get()
                            ->mapWithKeys(fn (StudentFee $fee) => [
                                $fee->id => "{$fee->period} · \${$fee->amount} · ".(FeeStatus::tryFrom($fee->status)?->getLabel() ?? $fee->status),
                            ])
                            ->all();
                    })
                    ->searchable()
                    ->nullable()
                    ->helperText('Vincula el pago a una cuota pendiente para que el estado se actualice automáticamente al aprobar. Déjalo vacío para pagos no vinculados.'),

                Select::make('payment_method')
                    ->label('Método de Pago')
                    ->options(PaymentMethod::class)
                    ->required(),

                Select::make('currency')
                    ->label('Moneda de Pago')
                    ->options([
                        'VES' => 'Bolívares (VES)',
                        'USD' => 'Dólares (USD)',
                        'EUR' => 'Euros (EUR)',
                    ])
                    ->default('VES')
                    ->required(),

                TextInput::make('amount')
                    ->label('Monto Pagado')
                    ->numeric()
                    ->required(),

                TextInput::make('exchange_rate')
                    ->label('Tasa de Cambio (BCV)')
                    ->numeric()
                    ->default(1.0000)
                    ->required(),

                TextInput::make('amount_in_usd')
                    ->label('Monto Equivalente en USD')
                    ->numeric()
                    ->prefix('$')
                    ->required(),

                TextInput::make('reference_number')
                    ->label('Número de Referencia / Hash')
                    ->placeholder('Ref. Pago Móvil, Zelle o Binance')
                    ->nullable(),

                Select::make('status')
                    ->label('Estado del Pago')
                    ->options(PaymentStatus::class)
                    ->default(PaymentStatus::Pending)
                    ->required(),

                FileUpload::make('receipt_path')
                    ->label('Comprobante (Capture / Foto / PDF)')
                    ->disk('public')
                    ->directory('payment-receipts')
                    ->maxSize(4096)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                    ->validationMessages([
                        'mimetypes' => 'El comprobante debe ser JPG, PNG, WEBP o PDF.',
                    ])
                    ->nullable()
                    ->columnSpanFull(),

                Textarea::make('rejection_reason')
                    ->label('Motivo de Rechazo (Opcional)')
                    ->nullable()
                    ->columnSpanFull(),
            ]);
    }
}