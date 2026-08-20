<?php

namespace App\Filament\Resources\Students\Schemas;
use App\Models\AcademicLevel;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select; 
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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

                Radio::make('gender')
                    ->label('Género')
                    ->options([
                        'female' => 'Femenino',
                        'male' => 'Masculino',
                    ]),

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

                DatePicker::make('registration_date')
                    ->label('Fecha de Inscripción')
                    ->default(now())
                    ->native(false)
                    ->displayFormat('d/m/Y'),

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

                Toggle::make('is_adult')
                    ->label('¿Es Mayor de Edad?')
                    ->default(false),

                Select::make('representative_id')
                    ->label('Representante Legal')
                    ->helperText('Dejar vacío si el estudiante es mayor de edad')
                    ->relationship('representative', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name} (C.I: {$record->id_document})")
                    ->searchable(['first_name', 'last_name', 'id_document'])
                    ->preload()
                    ->nullable(),

                CheckboxList::make('docs_submitted')
                    ->label('Recaudos Entregados (Físicos)')
                    ->options([
                        'photo' => 'Foto Carnet',
                        'id_copy' => 'Copia de Cédula',
                        'birth_certificate' => 'Partida de Nacimiento',
                    ])
                    ->columns(3)
                    ->columnSpanFull(),
                    
                    Select::make('academic_level_id')
                    ->label('Nivel Académico Inicial')
                    ->options(AcademicLevel::query()->where('is_active', true)->pluck('name', 'id'))
                    ->searchable()
                    ->preload()
                    ->dehydrated(false)
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->visible(fn (string $operation): bool => $operation === 'create'),
                            ]);
                    }
}