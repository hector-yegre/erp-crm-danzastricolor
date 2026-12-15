<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Models\AcademicLevel;
use App\Models\Representative;
use App\Models\Student;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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

            // 2B. PERFIL ESCOLAR (MENORES) O LABORAL / ESTUDIOS (ADULTOS)
            Section::make(fn ($get): string => (bool) $get('is_adult')
                ? 'Información Laboral y Estudios (Mayor de Edad)'
                : 'Información Escolar (Menor de Edad)')
                ->description(fn ($get): string => (bool) $get('is_adult')
                    ? 'Ocupación, dirección laboral y carrera universitaria (si estudia)'
                    : 'Completa estos datos únicamente si el niño o niña estudia actualmente')
                ->icon('heroicon-o-academic-cap')
                ->schema([
                    TextInput::make('occupation')
                        ->label('Ocupación')
                        ->placeholder('Ej: Ingeniero, Comerciante, Freelancer...')
                        ->maxLength(120)
                        ->visible(fn ($get): bool => (bool) $get('is_adult'))
                        ->required(fn ($get): bool => (bool) $get('is_adult'))
                        ->nullable(),

                    Textarea::make('work_address')
                        ->label('Dirección de Trabajo')
                        ->placeholder('Empresa o dirección laboral (opcional)')
                        ->rows(2)
                        ->maxLength(255)
                        ->visible(fn ($get): bool => (bool) $get('is_adult'))
                        ->nullable(),

                    Toggle::make('is_studying')
                        ->label(fn ($get): string => (bool) $get('is_adult')
                            ? '¿Estudia actualmente?'
                            : '¿El niño o niña estudia actualmente?')
                        ->live()
                        ->default(false)
                        ->columnSpanFull(),

                    TextInput::make('school_level')
                        ->label('Nivel Académico / Grado Escolar')
                        ->placeholder('Ej: Preescolar, 4to Grado, 2do Año...')
                        ->maxLength(100)
                        ->visible(fn ($get): bool => ! (bool) $get('is_adult') && (bool) $get('is_studying'))
                        ->required(fn ($get): bool => ! (bool) $get('is_adult') && (bool) $get('is_studying'))
                        ->nullable(),

                    TextInput::make('career')
                        ->label('Carrera que Estudia')
                        ->placeholder('Ej: Administración, Medicina, Ingeniería...')
                        ->maxLength(150)
                        ->visible(fn ($get): bool => (bool) $get('is_adult') && (bool) $get('is_studying'))
                        ->required(fn ($get): bool => (bool) $get('is_adult') && (bool) $get('is_studying'))
                        ->nullable(),

                    TextInput::make('institution_name')
                        ->label(fn ($get): string => (bool) $get('is_adult')
                            ? 'Universidad / Institución (opcional)'
                            : 'Nombre de la Institución Educativa')
                        ->placeholder(fn ($get): string => (bool) $get('is_adult')
                            ? 'Ej: UCV, UDO, IUT...'
                            : 'Ej: U.E. Colegio San José')
                        ->maxLength(150)
                        ->visible(fn ($get): bool => (bool) $get('is_studying'))
                        ->required(fn ($get): bool => ! (bool) $get('is_adult') && (bool) $get('is_studying'))
                        ->nullable(),

                    Textarea::make('institution_address')
                        ->label(fn ($get): string => (bool) $get('is_adult')
                            ? 'Dirección de la Institución (opcional)'
                            : 'Dirección de la Institución Educativa')
                        ->rows(2)
                        ->maxLength(255)
                        ->visible(fn ($get): bool => (bool) $get('is_studying'))
                        ->required(fn ($get): bool => ! (bool) $get('is_adult') && (bool) $get('is_studying'))
                        ->nullable()
                        ->columnSpanFull(),
                ])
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