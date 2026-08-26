<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Models\AcademicLevel;
use App\Models\Representative;
use App\Models\Student;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Schema;

class StudentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(static::getFormStudent());
    }

    public static function getFormStudent(): array
    {
        return [
            // 1. DATOS PERSONALES DEL ESTUDIANTE
            Section::make('')
                ->description('Información básica de identificación')
                ->icon('heroicon-o-user')
                ->schema([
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

                    ToggleButtons::make('gender')
                        ->label('Género')
                        ->options([
                            'female' => 'Femenino',
                            'male' => 'Masculino',
                        ])
                        ->inline() // <-- Forzar horizontal
                        ->required(),
                ])
                ->columns(2)
                ->columnSpanFull(),

            // 2. DOCUMENTACIÓN Y CONTACTO
            Section::make('')
                ->description('Datos de contacto y recaudos')
                ->icon('heroicon-o-identification')
                ->schema([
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
                        ->unique(Student::class, 'id_document', ignoreRecord: true)
                        ->validationMessages([
                            'unique' => 'Esta cédula ya se encuentra registrada.',
                            'required' => 'La cédula es requerida.',
                            'digits' => 'La cédula debe contener exactamente 8 dígitos.',
                        ])
                        ->rules(['digits:8', 'not_in:00000000'])
                        ->nullable(),

                    TextInput::make('email')
                        ->label('Correo Electrónico')
                        ->email()
                        ->endsWith(['@gmail.com', '@yahoo.com', '@hotmail.com', '@outlook.com', '.es'])
                        ->required(fn ($get) => $get('is_adult'))
                        ->unique(table: Student::class, column: 'email', ignoreRecord: true)
                        ->nullable(),

                    TextInput::make('phone')
                        ->label('Teléfono de Contacto')
                        ->tel()
                        ->required(fn ($get) => $get('is_adult'))
                        ->nullable(),

                    Select::make('representative_id')
                        ->label('Representante Legal')
                        ->options(fn () => Representative::query()->get()->mapWithKeys(fn ($rep) => [
                            $rep->id => "{$rep->first_name} {$rep->last_name} (C.I: {$rep->id_document})"
                        ]))
                        ->searchable()
                        ->preload()
                        ->visible(fn ($get) => ! $get('is_adult'))
                        ->required(fn ($get) => ! $get('is_adult'))
                        ->nullable()
                        ->columnSpanFull(),

                    CheckboxList::make('docs_submitted')
                        ->label('Recaudos Entregados (Físicos)')
                        ->options([
                            'photo' => 'Foto Carnet',
                            'id_copy' => 'Copia de Cédula',
                            'birth_certificate' => 'Partida de Nacimiento',
                        ])
                        ->columns(3)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),

            // 3. CONFIGURACIÓN DE INSCRIPCIÓN Y COBRO
            Section::make('')
                ->description('Parámetros de inscripción')
                ->icon('heroicon-o-currency-dollar')
                ->schema([
                    DatePicker::make('registration_date')
                        ->label('Fecha de Inscripción')
                        ->default(now())
                        ->native(false)
                        ->required(),

                    TextInput::make('payment_due_day')
                        ->label('Día de Cobro Mensual (1-28)')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(28)
                        ->default(5)
                        ->required(),

                    Select::make('status')
                        ->label('Estado Inicial')
                        ->options([
                            'active' => 'Activo',
                            'inactive' => 'Inactivo',
                            'suspended' => 'Suspendido',
                        ])
                        ->default('active')
                        ->required(),
                ])
                ->columns(3)
                ->columnSpanFull(),

            // 4. SECCIÓN ACADÉMICA (Solo al Crear)
            Section::make('Asignación de Nivel')
                ->visible(fn (string $operation): bool => $operation === 'create')
                ->schema([
                    Select::make('academic_level_id')
                        ->label('Nivel Académico Inicial')
                        ->options(fn () => AcademicLevel::query()->where('is_active', true)->pluck('name', 'id'))
                        ->searchable()
                        ->preload()
                        ->dehydrated(false)
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
        ];
    }
}