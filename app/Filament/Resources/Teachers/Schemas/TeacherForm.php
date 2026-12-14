<?php

namespace App\Filament\Resources\Teachers\Schemas;

use App\Models\Teacher;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TeacherForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(static::getForm());
    }

    public static function getForm(): array
    {
        return [
            Section::make('Información Personal')
                ->description('Datos de identificación del docente')
                ->icon('heroicon-o-user')
                ->schema([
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
                        ->extraInputAttributes(['inputmode' => 'numeric'])
                        ->unique(table: Teacher::class, column: 'id_document', ignoreRecord: true)
                        ->nullable(),
                    DatePicker::make('birth_date')
                        ->label('Fecha de Nacimiento')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->nullable(),
                    Select::make('gender')
                        ->label('Género')
                        ->options([
                            'female' => 'Femenino',
                            'male' => 'Masculino',
                        ])
                        ->nullable(),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),

            Section::make('Contacto y Ubicación')
                ->description('Datos de contacto del docente')
                ->icon('heroicon-o-identification')
                ->schema([
                    TextInput::make('email')
                        ->label('Correo Electrónico')
                        ->email()
                        ->maxLength(255)
                        ->nullable(),
                    TextInput::make('phone')
                        ->label('Teléfono de Contacto')
                        ->tel()
                        ->extraInputAttributes(['inputmode' => 'tel'])
                        ->maxLength(30)
                        ->nullable(),
                    TextInput::make('address')
                        ->label('Dirección')
                        ->maxLength(255)
                        ->nullable(),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),

            Section::make('Datos Bancarios')
                ->description('Cuenta para el pago de la mensualidad del docente')
                ->icon('heroicon-o-scale')
                ->schema([
                    TextInput::make('bank_name')
                        ->label('Banco')
                        ->placeholder('Ej: Banesco, BOD, Mercantil')
                        ->maxLength(100),
                    Select::make('bank_account_type')
                        ->label('Tipo de Cuenta')
                        ->options([
                            'ahorro' => 'Ahorro',
                            'corriente' => 'Corriente',
                        ])
                        ->nullable(),
                    TextInput::make('bank_account_number')
                        ->label('Número de Cuenta')
                        ->maxLength(50),
                    TextInput::make('bank_account_holder')
                        ->label('Titular de la Cuenta')
                        ->maxLength(100),
                    TextInput::make('bank_holder_document')
                        ->label('Cédula / RIF del Titular')
                        ->maxLength(30),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),

            Section::make('Remuneración y Estado')
                ->description('Mensualidad individual del docente y disponibilidad')
                ->icon('heroicon-o-banknotes')
                ->schema([
                    TextInput::make('monthly_amount')
                        ->label('Monto de Mensualidad')
                        ->numeric()
                        ->prefix('US$')
                        ->minValue(0)
                        ->step(0.01)
                        ->required(),
                    Toggle::make('is_active')
                        ->label('Docente Activo')
                        ->helperText('Al inactivar, no aparecerá disponible para asignar a nuevas clases.')
                        ->default(true),
                    Textarea::make('notes')
                        ->label('Notas')
                        ->rows(3)
                        ->placeholder('Observaciones, horarios preferidos, especialidades, etc.')
                        ->columnSpanFull(),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),

            Section::make('Acceso al Sistema')
                ->description('Cuenta de acceso del docente en el panel /tbprofesor para gestionar sus clases, estudiantes, formación académica y notificaciones.')
                ->icon('heroicon-o-user-group')
                ->schema([
                    Toggle::make('create_user')
                        ->label('Crear / activar cuenta de acceso para el docente')
                        ->helperText(fn (?Teacher $record): string => $record?->user
                            ? 'El docente ya tiene una cuenta de acceso. Si la dejas marcada se mantendrá y sincronizará.'
                            : 'Requiere que el docente tenga un correo electrónico registrado. El acceso será con rol Docente.')
                        ->default(fn (?Teacher $record): bool => $record?->user()->exists() ?? false)
                        ->live(),

                    TextInput::make('password_input')
                        ->label('Contraseña temporal (opcional)')
                        ->password()
                        ->revealable()
                        ->helperText('Si la dejas vacía se generará automáticamente. El docente recibirá un enlace para establecer su propia contraseña.')
                        ->visible(fn (Get $get): bool => (bool) $get('create_user')),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),
        ];
    }
}