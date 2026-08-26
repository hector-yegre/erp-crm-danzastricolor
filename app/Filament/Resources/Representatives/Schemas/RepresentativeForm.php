<?php

namespace App\Filament\Resources\Representatives\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

use App\Models\Representative;

use App\Models\Re;
class RepresentativeForm
{
    public static function getFormRepresentantive(bool $isWizard = false ): array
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
                ->dehydrated(false)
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

        
        return array_merge($fields,[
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

    public static function configure(Schema $schema): Schema
    {
        return $schema->components(self::getFormRepresentantive());
    }
}
