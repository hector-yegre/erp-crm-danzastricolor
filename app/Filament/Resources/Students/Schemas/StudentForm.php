<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Models\AcademicLevel;
use App\Models\Representative;
use App\Models\Student;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StudentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(static::getFormStudent());
    }

    /**
     * Campos del estudiante. En el Wizard de inscripción ($isWizard) NO se
     * muestra el selector de representante legal: el paso 2 del wizard lo
     * resuelve (representante existente o nuevo).
     */
    public static function getFormStudent(bool $isWizard = false): array
    {
        $contactFields = [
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
                ->extraInputAttributes(['inputmode' => 'numeric', 'pattern' => '[0-9]*'])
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
                ->extraInputAttributes(['inputmode' => 'email'])
                ->endsWith(['@gmail.com', '@yahoo.com', '@hotmail.com', '@outlook.com', '.es'])
                ->required(fn ($get) => $get('is_adult'))
                ->unique(table: Student::class, column: 'email', ignoreRecord: true)
                ->nullable(),

            TextInput::make('phone')
                ->label('Teléfono de Contacto')
                ->tel()
                ->extraInputAttributes(['inputmode' => 'tel'])
                ->required(fn ($get) => $get('is_adult'))
                ->nullable(),
        ];

        // Fuera del wizard (recurso Estudiantes) el administrador puede elegir
        // directamente el representante legal. En el wizard lo hace el paso 2.
        if (! $isWizard) {
            $contactFields[] = Select::make('representative_id')
                ->label('Representante Legal')
                ->options(fn () => Representative::query()->get()->mapWithKeys(fn ($rep) => [
                    $rep->id => "{$rep->first_name} {$rep->last_name} (C.I: {$rep->id_document})"
                ]))
                ->searchable()
                ->preload()
                ->visible(fn ($get) => ! $get('is_adult'))
                ->required(fn ($get) => ! $get('is_adult'))
                ->nullable()
                ->columnSpanFull();
        }

        $contactFields[] = CheckboxList::make('docs_submitted')
            ->label('Recaudos Entregados (Físicos)')
            ->options([
                'photo' => 'Foto Carnet',
                'id_copy' => 'Copia de Cédula',
                'birth_certificate' => 'Partida de Nacimiento',
            ])
            ->columns(['default' => 1, 'sm' => 3])
            ->columnSpanFull();

        return [
            // 1. DATOS PERSONALES DEL ESTUDIANTE
            Section::make('Información Personal')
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
                        ->displayFormat('d/m/Y')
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
                        ->inline()
                        ->required(),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),

            // 2. DOCUMENTACIÓN Y CONTACTO
            Section::make('Contacto y Recaudos')
                ->description('Datos de contacto y recaudos')
                ->icon('heroicon-o-identification')
                ->schema($contactFields)
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),

            // 3. CONFIGURACIÓN DE INSCRIPCIÓN Y COBRO
            Section::make('Inscripción y Pagos')
                ->description('Parámetros de inscripción')
                ->icon('heroicon-o-currency-dollar')
                ->schema([
                    DatePicker::make('registration_date')
                        ->label('Fecha de Inscripción')
                        ->default(now())
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),

                    TextInput::make('payment_due_day')
                        ->label('Día de Cobro Mensual (1-28)')
                        ->numeric()
                        ->extraInputAttributes(['inputmode' => 'numeric'])
                        ->minValue(1)
                        ->maxValue(28)
                        ->default(fn () => (int) \App\Models\Settings::instance()->default_fee_due_day ?: null)
                        ->helperText('Vacío = se usa el día parametrizado en Configuración.')
                        ->required(fn () => ! $isWizard && (int) \App\Models\Settings::instance()->default_fee_due_day <= 0),

                    TextInput::make('monthly_amount')
                        ->label('Mensualidad Acordada (USD)')
                        ->numeric()
                        ->prefix('$')
                        ->step(0.01)
                        ->minValue(0)
                        ->placeholder(fn () => '$ '.number_format((float) \App\Models\Settings::instance()->default_monthly_fee, 2))
                        ->helperText('Vacío = usa la mensualidad por defecto de Configuración (acuerdo mutuo).')
                        ->nullable(),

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
                ->columns(['sm' => 1, 'md' => 3])
                ->columnSpanFull(),

            // 4. SECCIÓN ACADÉMICA
            $isWizard
                ? Section::make('Asignación Académica Inicial (Opcional)')
                    ->description('Opcional: asigna desde ya el nivel académico y las clases iniciales del estudiante')
                    ->icon('heroicon-o-academic-cap')
                    ->schema([
                        Select::make('academic_level_id')
                            ->label('Nivel Académico Inicial')
                            ->options(fn (): array => AcademicLevel::query()
                                ->where('is_active', true)
                                ->orderBy('hierarchy')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->nullable(),

                        Select::make('initial_class_ids')
                            ->label('Clases Iniciales')
                            ->options(fn (): array => \App\Services\StudentEnrollmentService::activeClassOptions())
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->helperText('Puedes seleccionar una o varias clases activas con cupo disponible.')
                            ->nullable(),
                    ])
                    ->columns(['sm' => 1, 'md' => 2])
                    ->columnSpanFull()
                : Section::make('Asignación de Nivel')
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