<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Models\AcademicLevel;
use App\Models\Student;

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
                                ->live()
                                ->afterStateUpdated(function ($state, callable $set) {
                                    if ($state) {
                                        $age = \Carbon\Carbon::parse($state)->age;
                                        $isAdult = $age >= 18;

                                        $set('is_adult', $isAdult);

                                        if ($isAdult) {
                                            $set('has_id_document', true);
                                        }
                                    }
                                }),

                Radio::make('gender')
                    ->label('Género')
                    ->options([
                        'female' => 'Femenino',
                        'male' => 'Masculino',
                    ])->required()
                    ->columns(2),
                Toggle::make('is_adult')
                        ->label('¿Es Mayor de Edad?')
                        ->disabled()
                        ->dehydrated(),

                Toggle::make('has_id_document')
                        ->label('¿Tiene Cédula de Identidad?')
                        ->live()
                        ->default(false)
                        ->visible(fn ($get) => ! $get('is_adult'))
                        ->dehydrated(),

                
                TextInput::make('id_document')
                    ->label('Cédula del Alumno')
                        ->required(fn ($get) => $get('is_adult') || $get('has_id_document'))
                        ->visible(fn ($get) => $get('is_adult') || $get('has_id_document'))
                        ->live(onBlur: true)
                        ->unique(Student::class, 'id_document', ignoreRecord: true)                        ->validationMessages([
                            'unique' => 'Esta cédula ya se encuentra registrada en el sistema.',
                            'required' => 'La cédula es requerida para alumnos mayores de edad o declarados con documento.',
                            'digits' => 'La cédula debe contener exactamente 8 dígitos.',
                        ])
                        ->rules([
                            'digits:8',
                            'not_in:00000000',
                        ])
                        ->nullable(),

                TextInput::make('email')
                ->label('Correo del Alumno')
                            ->email()
                            ->endsWith(['@gmail.com', '@yahoo.com', '@hotmail.com', '@outlook.com', '.es'])
                            ->required(fn ($get) => $get('is_adult'))
                            ->unique(table: Student::class, column: 'email')
                            ->validationMessages([
                                'unique' => 'Este correo electrónico ya pertenece a otro estudiante.',
                                'required' => 'El correo es obligatorio si el alumno es mayor de edad.',
                                'ends_with' => 'Por favor ingrese un dominio de correo válido (Gmail, Yahoo, Hotmail, Outlook).',
                            ]),
              
                TextInput::make('phone')
                   ->label('Teléfono del Alumno')
                    ->tel()
                    ->required(fn ($get) => $get('is_adult'))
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

                DatePicker::make('registration_date')
                    ->label('Fecha de Inscripción')
                    ->default(now())
                    ->required(),

                TextInput::make('payment_due_day')
                    ->label('Día de Cobro de mesualidad (1-31)')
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