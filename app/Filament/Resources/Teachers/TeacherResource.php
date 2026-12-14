<?php

namespace App\Filament\Resources\Teachers;

use App\Filament\Resources\Teachers\Pages\CreateTeacher;
use App\Filament\Resources\Teachers\Pages\EditTeacher;
use App\Filament\Resources\Teachers\Pages\ListTeachers;
use App\Filament\Resources\Teachers\Pages\ViewTeacher;
use App\Filament\Resources\Teachers\RelationManagers\ClassesRelationManager;
use App\Filament\Resources\Teachers\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Teachers\Schemas\TeacherForm;
use App\Filament\Resources\Teachers\Tables\TeachersTable;
use App\Models\Teacher;
use BackedEnum;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class TeacherResource extends Resource
{
    protected static ?string $model = Teacher::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $recordTitleAttribute = 'first_name';
    protected static ?string $navigationLabel = 'Docentes';
    protected static ?string $pluralModelLabel = 'Docentes';
    protected static ?string $modelLabel = 'Docente';
    protected static UnitEnum|string|null $navigationGroup = 'Control de estudio';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdminOrRoot();
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return static::canAccess();
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return static::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return TeacherForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TeachersTable::configure($table);
    }

    // VISTA DE SOLO LECTURA (INFOLIST OPTIMIZADA)
    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Información Personal')
                    ->icon('heroicon-o-user')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('first_name')
                            ->label('Nombres'),
                        TextEntry::make('last_name')
                            ->label('Apellidos'),
                        TextEntry::make('id_document')
                            ->label('Cédula / Pasaporte')
                            ->placeholder('S/I'),
                        TextEntry::make('birth_date')
                            ->label('Fecha de Nacimiento')
                            ->date('d/m/Y')
                            ->placeholder('S/I'),
                        TextEntry::make('gender')
                            ->label('Género')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'female' => 'Femenino',
                                'male' => 'Masculino',
                                default => $state ?? 'S/I',
                            }),
                    ])
                    ->columns(['default' => 1, 'sm' => 2, 'md' => 4]),

                Section::make('Contacto y Ubicación')
                    ->icon('heroicon-o-identification')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('email')
                            ->label('Correo Electrónico')
                            ->placeholder('Sin correo'),
                        TextEntry::make('phone')
                            ->label('Teléfono de Contacto')
                            ->placeholder('Sin teléfono'),
                        TextEntry::make('address')
                            ->label('Dirección')
                            ->placeholder('Sin dirección'),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Section::make('Datos Bancarios')
                    ->icon('heroicon-o-scale')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('bank_name')
                            ->label('Banco')
                            ->placeholder('Sin datos'),
                        TextEntry::make('bank_account_type')
                            ->label('Tipo de Cuenta')
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'ahorro' => 'Ahorro',
                                'corriente' => 'Corriente',
                                default => 'S/I',
                            }),
                        TextEntry::make('bank_account_number')
                            ->label('Número de Cuenta')
                            ->placeholder('S/I'),
                        TextEntry::make('bank_account_holder')
                            ->label('Titular')
                            ->placeholder('S/I'),
                        TextEntry::make('bank_holder_document')
                            ->label('Cédula / RIF del Titular')
                            ->placeholder('S/I'),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Section::make('Remuneración y Estado')
                    ->icon('heroicon-o-banknotes')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('monthly_amount')
                            ->label('Monto de Mensualidad')
                            ->money('USD'),
                        TextEntry::make('activeClasses')
                            ->label('Clases Vigentes')
                            ->badge()
                            ->color('primary')
                            ->state(fn (Teacher $record): int => $record->activeClasses()->count()),
                        TextEntry::make('is_active')
                            ->label('Estado')
                            ->badge()
                            ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Activo' : 'Inactivo'),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Section::make('Acceso al Sistema')
                    ->icon('heroicon-o-user-group')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('user.email')
                            ->label('Correo de la cuenta')
                            ->visible(fn (Teacher $record): bool => $record->user !== null)
                            ->placeholder('Sin cuenta de acceso'),
                        TextEntry::make('user.is_active')
                            ->label('Estado de la cuenta')
                            ->visible(fn (Teacher $record): bool => $record->user !== null)
                            ->badge()
                            ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Activa' : 'Inactiva'),
                        TextEntry::make('user.email')
                            ->label('Acceso al panel docente')
                            ->visible(fn (Teacher $record): bool => $record->user === null)
                            ->formatStateUsing(fn (): string => 'Sin cuenta de acceso (/tbprofesor)')
                            ->color('gray')
                            ->placeholder('—'),
                    ])
                    ->columns(['default' => 1, 'sm' => 2]),

                Section::make('Notas Adicionales')
                    ->icon('heroicon-o-document-text')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('notes')
                            ->label('Notas')
                            ->placeholder('Sin notas'),
                    ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ClassesRelationManager::class,
            PaymentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTeachers::route('/'),
            'create' => CreateTeacher::route('/create'),
            'view' => ViewTeacher::route('/{record}'),
            'edit' => EditTeacher::route('/{record}/edit'),
        ];
    }
}