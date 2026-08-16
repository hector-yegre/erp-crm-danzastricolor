<?php

namespace App\Filament\Resources\Students\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select; 
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class StudentForm
{
    

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('first_name')
                    ->label('Nombres')
                    ->required()
                    ->minLength(2)
                    ->maxLength(50),

                TextInput::make('last_name')
                    ->label('Apellidos')
                    ->required()
                    ->minLength(2)
                    ->maxLength(50),

                DatePicker::make('birth_date')
                    ->label('Fecha de Nacimiento')
                    ->required()
                    ->native(false)
                    ->displayFormat('d/m/Y'),

                TextInput::make('id_document')
                    ->label('Cédula / Pasaporte')
                    ->placeholder('V-12345678 (Opcional si es menor)')
                    ->unique(ignoreRecord: true)
                    ->nullable(),

                TextInput::make('email')
                    ->label('Correo Electrónico')
                    ->email()
                    ->unique(ignoreRecord: true)
                    ->nullable(),

                TextInput::make('phone')
                    ->label('Teléfono de Contacto')
                    ->tel()
                    ->nullable(),

                TextInput::make('payment_due_day')
                    ->label('Día de Cobro Mensual (1-31)')
                    ->numeric()
                    ->default(5)
                    ->required(),

                Select::make('status')
                    ->label('Estado')
                    ->options([
                        'active' => 'Activo',
                        'inactive' => 'Inactivo',
                        'suspended' => 'Suspendido',
                    ])
                    ->default('active')
                    ->required(),

                Select::make('representative_id')
                    ->label('Representante Legal')
                    ->helperText('Dejar vacío si el estudiante es mayor de edad')
                    ->relationship('representative', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name} (C.I: {$record->id_document})")
                    ->searchable(['first_name', 'last_name', 'id_document'])
                    ->preload()
                    ->nullable(),
            ]);
    }
}
