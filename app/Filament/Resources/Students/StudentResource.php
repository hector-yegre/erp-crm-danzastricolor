<?php

namespace App\Filament\Resources\Students;

use App\Filament\Resources\Students\Pages\CreateStudent;
use App\Filament\Resources\Students\Pages\EditStudent;
use App\Filament\Resources\Students\Pages\ListStudents;
use App\Filament\Resources\Students\Pages\ViewStudent;
use App\Filament\Resources\Students\RelationManagers\AcademicLevelsRelationManager;
use App\Filament\Resources\Students\RelationManagers\ClassesRelationManager;
use App\Filament\Resources\Students\RelationManagers\RepresentativesRelationManager;
use App\Filament\Resources\Students\Schemas\StudentForm;
use App\Filament\Resources\Students\Tables\StudentsTable;
use App\Models\Student;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class StudentResource extends Resource
{
    protected static ?string $model = Student::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'first_name';
    protected static ?string $navigationLabel = 'Estudiantes';
    protected static ?string $pluralModelLabel = 'Estudiantes';
    protected static ?string $modelLabel = 'Estudiante';
    protected static UnitEnum|string|null $navigationGroup = 'Control de estudio';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isStaff();
    }

    public static function canForceDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return (bool) auth()->user()?->isRoot();
    }

    public static function canForceDeleteAny(): bool
    {
        return (bool) auth()->user()?->isRoot();
    }

    public static function form(Schema $schema): Schema
    {
        return StudentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentsTable::configure($table);
    }

    // VISTA DE SOLO LECTURA (INFOLIST OPTIMIZADA)
    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos del Estudiante')
                    ->icon('heroicon-o-user')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('first_name')
                            ->label('Nombres'),
                        TextEntry::make('last_name')
                            ->label('Apellidos'),
                        TextEntry::make('id_document')
                            ->label('Cédula del Alumno')
                            ->placeholder('S/I'),
                        TextEntry::make('birth_date')
                            ->label('Fecha de Nacimiento')
                            ->date('d/m/Y'),
                        TextEntry::make('gender')
                            ->label('Género')
                            ->badge()
                            ->formatStateUsing(fn ($state) => match ($state) {
                                'female' => 'Femenino',
                                'male' => 'Masculino',
                                default => $state,
                            }),
                    ])
                    ->columns(['default' => 1, 'sm' => 2, 'md' => 4]),

                Section::make('Contacto y Representante')
                    ->icon('heroicon-o-identification')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('email')
                            ->label('Correo Electrónico')
                            ->placeholder('Sin correo'),
                        TextEntry::make('phone')
                            ->label('Teléfono de Contacto')
                            ->placeholder('Sin teléfono'),
                        TextEntry::make('representative.first_name')
                            ->label('Representante(s) Legal(es)')
                            ->formatStateUsing(function (Student $record): string {
                                $reps = $record->representatives()->get();
                                if ($reps->isEmpty()) {
                                    return $record->representative
                                        ? "{$record->representative->full_name} (C.I: {$record->representative->id_document})"
                                        : 'No aplica (Mayor de edad)';
                                }

                                return $reps->map(function ($rep): string {
                                    $rel = $rep->pivot->relationship ? " · {$rep->pivot->relationship}" : '';
                                    $portal = $rep->pivot->portal_authorized ? ' [Portal]' : '';

                                    return "{$rep->full_name}{$rel} (CI: {$rep->id_document}){$portal}";
                                })->implode(' | ');
                            }),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Section::make('Perfil Escolar / Laboral')
                    ->icon('heroicon-o-academic-cap')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('occupation')
                            ->label('Ocupación')
                            ->visible(fn (Student $record): bool => (bool) $record->is_adult)
                            ->placeholder('No registrada'),
                        TextEntry::make('work_address')
                            ->label('Dirección de Trabajo')
                            ->visible(fn (Student $record): bool => (bool) $record->is_adult)
                            ->placeholder('No registrada'),
                        TextEntry::make('is_studying')
                            ->label('¿Estudia actualmente?')
                            ->badge()
                            ->color(fn (?bool $state): string => $state ? 'success' : 'gray')
                            ->formatStateUsing(fn (?bool $state): string => $state ? 'Sí' : 'No'),
                        TextEntry::make('school_level')
                            ->label('Nivel / Grado Escolar')
                            ->visible(fn (Student $record): bool => ! (bool) $record->is_adult && (bool) $record->is_studying)
                            ->placeholder('—'),
                        TextEntry::make('career')
                            ->label('Carrera que Estudia')
                            ->visible(fn (Student $record): bool => (bool) $record->is_adult && (bool) $record->is_studying)
                            ->placeholder('—'),
                        TextEntry::make('institution_name')
                            ->label('Institución Educativa')
                            ->visible(fn (Student $record): bool => (bool) $record->is_studying)
                            ->placeholder('—'),
                        TextEntry::make('institution_address')
                            ->label('Dirección de la Institución')
                            ->visible(fn (Student $record): bool => (bool) $record->is_studying)
                            ->placeholder('—'),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),

                Section::make('Inscripción')
                    ->icon('heroicon-o-currency-dollar')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('registration_date')
                            ->label('Fecha de Inscripción')
                            ->date('d/m/Y'),
                        TextEntry::make('payment_due_day')
                            ->label('Día de Cobro Mensual'),
                        TextEntry::make('monthly_amount')
                            ->label('Mensualidad Acordada')
                            ->placeholder('Usa Configuración (default)')
                            ->formatStateUsing(fn ($state) => $state !== null && $state !== '' ? '$ '.number_format((float) $state, 2) : null),
                        TextEntry::make('status')
                            ->label('Estado')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'active', 'Activo' => 'success',
                                'inactive', 'Inactivo' => 'danger',
                                'suspended', 'Suspendido' => 'warning',
                                default => 'gray',
                            }),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),
                Section::make('Resumen de Récord Académico')
                    ->icon('heroicon-o-academic-cap')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('current_level_summary')
                            ->label('Nivel Académico Vigente')
                            ->badge()
                            ->color('primary')
                            ->state(fn (Student $record): string => $record->currentAcademicLevel()->value('academic_levels.name') ?? 'Sin nivel activo'),
                        TextEntry::make('active_classes_summary')
                            ->label('Clases Activas')
                            ->badge()
                            ->color('success')
                            ->state(fn (Student $record): int => $record->enrollments()->where('is_active', true)->count()),
                        TextEntry::make('history_classes_summary')
                            ->label('Clases en Historial (transferidas / finalizadas / retiradas)')
                            ->badge()
                            ->color('info')
                            ->state(fn (Student $record): int => $record->enrollments()->where('is_active', false)->count()),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RepresentativesRelationManager::class,
            AcademicLevelsRelationManager::class,
            ClassesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudents::route('/'),
            'create' => CreateStudent::route('/create'),
            'view' => ViewStudent::route('/{record}'),
            'edit' => EditStudent::route('/{record}/edit'),
        ];
    }
}