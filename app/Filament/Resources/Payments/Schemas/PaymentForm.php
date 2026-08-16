<?php

namespace App\Filament\Resources\Payments\Schemas;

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
                    ->required(),

                Select::make('payment_method')
                    ->label('Método de Pago')
                    ->options([
                        'pago_movil' => 'Pago Móvil',
                        'transferencia_bs' => 'Transferencia Bs.',
                        'efectivo_bs' => 'Efectivo Bs.',
                        'efectivo_usd' => 'Efectivo USD',
                        'zelle' => 'Zelle',
                        'binance' => 'Binance (USDT)',
                        'punto_de_venta' => 'Punto de Venta',
                    ])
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
                    ->options([
                        'pending' => 'Pendiente',
                        'approved' => 'Aprobado',
                        'rejected' => 'Rechazado',
                    ])
                    ->default('pending')
                    ->required(),

                FileUpload::make('receipt_path')
                    ->label('Comprobante (Capture / Foto)')
                    ->image()
                    ->directory('payment-receipts')
                    ->nullable()
                    ->columnSpanFull(),

                Textarea::make('rejection_reason')
                    ->label('Motivo de Rechazo (Opcional)')
                    ->nullable()
                    ->columnSpanFull(),
            ]);
    }
}