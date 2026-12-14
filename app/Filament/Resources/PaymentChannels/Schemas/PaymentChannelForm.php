<?php

namespace App\Filament\Resources\PaymentChannels\Schemas;

use App\Enums\PaymentChannelCategory;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PaymentChannelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(static::getForm());
    }

    public static function getForm(): array
    {
        return [
            Section::make('Identificación del Canal')
                ->description('Nombre y tipo de canal de pago')
                ->icon('heroicon-o-wallet')
                ->schema([
                    TextInput::make('name')
                        ->label('Nombre del Canal')
                        ->placeholder('Ej: Pago Móvil Banesco · 0414-555-1234')
                        ->required()
                        ->unique(table: 'payment_channels', column: 'name', ignoreRecord: true)
                        ->maxLength(100),
                    Select::make('category')
                        ->label('Tipo de Canal')
                        ->options(collect(PaymentChannelCategory::cases())->mapWithKeys(
                            fn (PaymentChannelCategory $category): array => [$category->value => $category->getLabel()]
                        ))
                        ->default('bank')
                        ->live()
                        ->required(),
                    Toggle::make('is_active')
                        ->label('Activo')
                        ->helperText('Solo los canales activos aparecen como método de pago.')
                        ->default(true),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),

            Section::make('Datos del Beneficiario')
                ->description('Datos para que el padre/familiar realice el pago')
                ->icon('heroicon-o-identification')
                ->visible(fn ($get): bool => in_array($get('category'), [
                    PaymentChannelCategory::Bank->value,
                    PaymentChannelCategory::MobilePayment->value,
                    PaymentChannelCategory::UsdWallet->value,
                ], true))
                ->schema([
                    TextInput::make('institution')
                        ->label('Banco / Plataforma')
                        ->placeholder('Ej: Banesco, BOD, Zelle, Binance')
                        ->maxLength(100),
                    TextInput::make('account_holder')
                        ->label('Titular de la Cuenta')
                        ->placeholder('Nombre del titular')
                        ->maxLength(100),
                    TextInput::make('holder_document')
                        ->label('Cédula / RIF del Titular')
                        ->maxLength(30),
                    Select::make('account_type')
                        ->label('Tipo de Cuenta')
                        ->options([
                            'ahorro' => 'Ahorro',
                            'corriente' => 'Corriente',
                        ])
                        ->visible(fn ($get): bool => $get('category') === PaymentChannelCategory::Bank->value)
                        ->nullable(),
                    TextInput::make('account_number')
                        ->label('Número de Cuenta / Billetera')
                        ->placeholder('CCA, cuenta bancaria o ID de billetera')
                        ->maxLength(50),
                    TextInput::make('phone')
                        ->label('Teléfono / Banco (Pago Móvil)')
                        ->placeholder('Ej: 0414-555-1234 / Banco 0134')
                        ->tel()
                        ->visible(fn ($get): bool => in_array($get('category'), [
                            PaymentChannelCategory::MobilePayment->value,
                            PaymentChannelCategory::Bank->value,
                        ], true))
                        ->maxLength(30),
                    TextInput::make('email')
                        ->label('Correo / Alias (Zelle)')
                        ->placeholder('Ej: cuentas@escuela.com')
                        ->email()
                        ->visible(fn ($get): bool => $get('category') === PaymentChannelCategory::UsdWallet->value)
                        ->maxLength(255),
                    Textarea::make('instructions')
                        ->label('Instrucciones para el Pago')
                        ->rows(3)
                        ->placeholder('Pasos, cuotas, bancos asociados, etc.')
                        ->columnSpanFull(),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),
        ];
    }
}