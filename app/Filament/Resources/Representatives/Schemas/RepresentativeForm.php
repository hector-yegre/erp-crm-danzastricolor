<?php

namespace App\Filament\Resources\Representatives\Schemas;

use App\Models\Representative;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RepresentativeForm
{
    public static function getFormRepresentantive(bool $isWizard = false): array
    {
        $fields = [];

        if ($isWizard) {
            $fields[] = Select::make('existing_representative_id')
                ->label('¿Es un representante ya registrado?')
                ->placeholder('Selecciona para autocompletar la información')
                ->options(fn () => Representative::query()
                    ->get()
                    ->mapWithKeys(fn ($rep) => [
                        $rep->id => "{$rep->first_name} {$rep->last_name} (C.I: {$rep->id_document})"
                    ])
                )
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function ($state, Set $set) {
                    if (! $state) {
                        return;
                    }

                    $rep = Representative::find($state);

                    if ($rep) {
                        $set('first_name', $rep->first_name);
                        $set('last_name', $rep->last_name);
                        $set('id_document', $rep->id_document);
                        $set('phone', $rep->phone);
                        $set('email', $rep->email);
                        $set('address', $rep->address);
                    }
                })
                ->columnSpanFull();
        }

        return array_merge($fields, [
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
                ->maxLength(100)
                ->columnSpanFull(),

            Textarea::make('address')
                ->label('Dirección de Habitación')
                ->nullable()
                ->rows(3)
                ->maxLength(255)
                ->columnSpanFull(),
        ]);
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1) // Fuerza al esquema contenedor a usar todo el espacio horizontal
            ->components([
                Section::make('Información del Representante')
                    ->description('Gestiona la información personal y de contacto')
                    ->schema(self::getFormRepresentantive())
                    ->columns(2)
                    ->columnSpanFull(), // Estira la tarjeta al 100% del contenedor en escritorio
            ]);
    }
}