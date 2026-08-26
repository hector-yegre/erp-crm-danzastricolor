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
    public static function getFormPayment(bool $isWizard = false): array
    {
        $fields = [];

        // 1. Campos que SOLO deben verse fuera del Wizard (Módulo independiente)
        if (! $isWizard) {
            $fields[] = Select::make('student_id')
                ->label('Estudiante')
                ->options(fn () => \App\Models\Student::query()
                    ->get()
                    ->mapWithKeys(fn ($student) => [
                        $student->id => "{$student->first_name} {$student->last_name} (C.I: " . ($student->id_document ?? 'Sin CI') . ")"
                    ])
                )
                ->searchable()
                ->preload()
                ->live()
                ->required();

            $fields[] = Select::make('student_fee_id')
                ->label('Cuota a Pagar (Opcional)')
                ->options(function ($get): array {
                    $studentId = $get('student_id');

                    if (! $studentId) {
                        return [];
                    }

                    return StudentFee::query()
                        ->where('student_id', $studentId)
                        ->whereNot('status', FeeStatus::Paid->value)
                        ->orderBy('period')
                        ->get()
                        ->mapWithKeys(fn (StudentFee $fee) => [
                            $fee->id => "{$fee->period} · \${$fee->amount} · " . (FeeStatus::tryFrom($fee->status)?->getLabel() ?? $fee->status),
                        ])
                        ->all();
                })
                ->searchable()
                ->nullable()
                ->helperText('Vincula el pago a una cuota pendiente para que el estado se actualice automáticamente al aprobar.');
        }

        // 2. Campos compartidos (Wizard + Módulo independiente)
        return array_merge($fields, [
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
                ->live()
                ->afterStateUpdated(fn ($get, $set) => static::calculateUsdEquivalent($get, $set))
                ->required(),

            TextInput::make('amount')
                ->label('Monto Pagado')
                ->numeric()
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($get, $set) => static::calculateUsdEquivalent($get, $set))
                ->required(),

            TextInput::make('exchange_rate')
                ->label('Tasa de Cambio (BCV)')
                ->numeric()
                ->default(1.0000)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($get, $set) => static::calculateUsdEquivalent($get, $set))
                ->required(),

            TextInput::make('amount_in_usd')
                ->label('Monto Equivalente en USD')
                ->numeric()
                ->prefix('$')
                ->readOnly()
                ->dehydrated()
                ->required(),

            TextInput::make('reference_number')
                ->label('Número de Referencia / Hash')
                ->placeholder('Ref. Pago Móvil, Zelle o Binance')
                ->required(),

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

    public static function configure(Schema $schema): Schema
    {
        return $schema->components(self::getFormPayment());
    }

    /**
     * Calcula automáticamente el monto equivalente en USD.
     */
    protected static function calculateUsdEquivalent($get, $set): void
    {
        $amount = (float) $get('amount');
        $rate = (float) $get('exchange_rate');
        $currency = $get('currency');

        if (! $amount) {
            $set('amount_in_usd', null);
            return;
        }

        // Si la moneda es USD, el equivalente es el mismo monto
        if ($currency === 'USD') {
            $set('amount_in_usd', number_format($amount, 2, '.', ''));
            return;
        }

        // Si es Bolívares o Euros, aplica la división según la tasa ingresada
        if ($rate > 0) {
            $usdAmount = round($amount / $rate, 2);
            $set('amount_in_usd', number_format($usdAmount, 2, '.', ''));
        } else {
            $set('amount_in_usd', null);
        }
    }
}