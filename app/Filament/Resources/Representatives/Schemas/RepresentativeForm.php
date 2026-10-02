<?php

namespace App\Filament\Resources\Representatives\Schemas;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class RepresentativeForm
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

                TextInput::make('id_document')
                    ->label('Cédula / Pasaporte')
                    ->placeholder('V-12345678')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->minLength(5)
                    ->maxLength(20),

                TextInput::make('phone')
                    ->label('Teléfono de Contacto')
                    ->tel()
                    ->required()
                    ->minLength(6)
                    ->maxLength(20),

                TextInput::make('email')
                    ->label('Correo Electrónico')
                    ->email()
                    ->nullable()
                    ->maxLength(100),

                Textarea::make('address')
                    ->label('Dirección de Habitación')
                    ->nullable()
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }
}
