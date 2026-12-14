<?php

namespace App\Filament\Resources\Students\RelationManagers;

use App\Enums\EnrollmentStatus;
use App\Models\AcademicLevel;
use App\Models\CourseClass;
use App\Models\CourseClassStudent;
use App\Services\CourseClassPaymentService;
use App\Services\StudentEnrollmentService;
use App\Services\StudentFeesService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClassesRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'Historial de Clases';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-book-open';

    public static function getBadge(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->enrollments()->where('is_active', true)->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        $levelsMap = AcademicLevel::query()->pluck('name', 'id')->all();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['courseClass', 'academicLevel'])
                ->orderByDesc('is_active')
                ->orderByDesc('enrolled_at')
                ->orderByDesc('id'))
            ->heading(function (): string {
                $student = $this->getOwnerRecord();

                return "Historial de Clases de {$student->full_name}";
            })
            ->headerActions([
                Action::make('enrollClass')
                    ->label('Inscribir en Clase')
                    ->icon('heroicon-o-plus-circle')
                    ->color('primary')
                    ->form(fn (): array => [
                        Select::make('course_class_id')
                            ->label('Clase / Formación')
                            ->options(fn (): array => StudentEnrollmentService::activeClassOptions())
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('academic_level')
                            ->label('Nivel Académico')
                            ->options($levelsMap)
                            ->default(fn () => $this->getOwnerRecord()->currentAcademicLevel()->value('academic_levels.id'))
                            ->searchable()
                            ->nullable(),

                        DatePicker::make('enrolled_at')
                            ->label('Fecha de Ingreso')
                            ->default(now())
                            ->required(),

                        Toggle::make('exonerated')
                            ->label('Beca / Exoneración de mensualidades')
                            ->helperText('Si está activo, el estudiante NO será cobrado por esta clase ni mensualidades.')
                            ->live()
                            ->default(false),

                        Textarea::make('exoneration_reason')
                            ->label('Motivo de la Beca / Exoneración')
                            ->rows(2)
                            ->placeholder('Ej: beca por desempeño, convenio...')
                            ->visible(fn (Get $get): bool => (bool) $get('exonerated')),

                        Toggle::make('allow_overcapacity')
                            ->label('Permitir sobre-cupo (excepción administrativa)')
                            ->helperText('Autoriza inscribir aunque la clase haya alcanzado su capacidad máxima.')
                            ->default(false)
                            ->visible(fn (): bool => (bool) auth()->user()?->isAdminOrRoot()),
                    ])
                    ->action(function (array $data): void {
                        $student = $this->getOwnerRecord();
                        $class = CourseClass::find($data['course_class_id']);

                        if (! $class) {
                            Notification::make()->danger()->title('Clase no encontrada')->send();

                            return;
                        }

                        try {
                            StudentEnrollmentService::enroll(
                                student: $student,
                                class: $class,
                                attrs: [
                                    'academic_level' => $data['academic_level'] ?? null,
                                    'enrolled_at' => $data['enrolled_at'] ?? now()->toDateString(),
                                    'exonerated' => (bool) ($data['exonerated'] ?? false),
                                    'exoneration_reason' => $data['exoneration_reason'] ?? null,
                                ],
                                allowOvercapacity: (bool) ($data['allow_overcapacity'] ?? false),
                            );

                            Notification::make()
                                ->success()
                                ->title('Estudiante inscrito')
                                ->body("{$student->full_name} fue inscrito/a en {$class->name}.")
                                ->send();
                        } catch (DomainException $e) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo inscribir')
                                ->body($e->getMessage())
                                ->send();
                        }
                    }),
            ])
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('courseClass.name')
                            ->label('Clase / Materia')
                            ->weight(FontWeight::Bold)
                            ->icon('heroicon-m-book-open')
                            ->color('primary')
                            ->grow(),

                        TextColumn::make('status')
                            ->badge()
                            ->color(fn (?string $state): string => EnrollmentStatus::tryFrom((string) $state)?->getColor() ?? 'gray')
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'active' => 'En Curso',
                                'finished' => 'Finalizado',
                                'transferred' => 'Transferido',
                                'dropped' => 'Retirado',
                                default => $state ?? 'Sin estado',
                            })
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center pb-2 border-b border-gray-100 dark:border-gray-800']),

                    Split::make([
                        TextColumn::make('academicLevel.name')
                            ->prefix('Nivel: ')
                            ->placeholder('Sin asignar')
                            ->color('gray')
                            ->size('sm'),

                        TextColumn::make('enrolled_at')
                            ->icon('heroicon-m-calendar')
                            ->prefix('Ingreso: ')
                            ->date('d/m/Y')
                            ->color('gray')
                            ->size('sm'),

                        TextColumn::make('finished_at')
                            ->icon('heroicon-m-clock')
                            ->prefix('Salida: ')
                            ->formatStateUsing(function ($state, CourseClassStudent $record): string {
                                if (! empty($state)) {
                                    return \Carbon\Carbon::parse($state)->format('d/m/Y');
                                }

                                return $record->is_active ? 'En curso' : 'Cerrado';
                            })
                            ->color('gray')
                            ->size('sm'),
                    ])->extraAttributes(['class' => 'pt-2 text-xs text-gray-500']),

                    TextColumn::make('exonerated')
                        ->badge()
                        ->color(fn (?bool $state): string => $state ? 'success' : 'gray')
                        ->icon(fn (?bool $state): ?string => $state ? 'heroicon-m-academic-cap' : null)
                        ->formatStateUsing(fn (?bool $state): ?string => $state ? 'Beca / Exonerado' : null)
                        ->placeholder(''),
                ])
                    ->space(2)
                    ->extraAttributes([
                        'class' => 'p-4 my-1 bg-white dark:bg-gray-900 rounded-xl shadow-sm border-l-4 border-info-500 hover:shadow-md transition-all',
                    ]),
            ])
            ->contentGrid(['default' => 1])
            ->filters([
                Filter::make('solo_vigentes')
                    ->label('Vigentes')
                    ->query(fn (Builder $query): Builder => $query->where('is_active', true))
                    ->default(),

                Filter::make('solo_historial')
                    ->label('Historial (transferidas / finalizadas / retiradas)')
                    ->query(fn (Builder $query): Builder => $query->where('is_active', false)),
            ])
            ->recordActions([
                Action::make('transferClass')
                    ->label('Cambiar de Clase')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('warning')
                    ->visible(fn (CourseClassStudent $record): bool => (bool) $record->is_active)
                    ->modalHeading(fn (CourseClassStudent $record): string => 'Cambiar de clase: '.($record->courseClass?->name ?? ''))
                    ->modalDescription('Cierra la inscripción actual como "Transferido" (conservando el historial) y abre una nueva inscripción activa en la clase destino. No afecta otras clases activas paralelas.')
                    ->fillForm(fn (CourseClassStudent $record): array => [
                        'transfer_date' => now()->toDateString(),
                        'academic_level' => $record->academic_level,
                        'exonerated' => (bool) $record->exonerated,
                        'exoneration_reason' => $record->exoneration_reason,
                        'allow_overcapacity' => false,
                    ])
                    ->form(fn (CourseClassStudent $record): array => [
                        Select::make('target_class_id')
                            ->label('Clase Destino')
                            ->options(fn (): array => StudentEnrollmentService::activeClassOptions($record->course_class_id))
                            ->searchable()
                            ->preload()
                            ->required(),

                        DatePicker::make('transfer_date')
                            ->label('Fecha del Cambio')
                            ->default(now())
                            ->required(),

                        Select::make('academic_level')
                            ->label('Nivel Académico en la Nueva Clase')
                            ->options($levelsMap)
                            ->searchable()
                            ->nullable(),

                        Toggle::make('exonerated')
                            ->label('Mantener Beca / Exoneración')
                            ->helperText('Se precarga el estado de beca de la clase origen; puedes modificarlo.')
                            ->live(),

                        Textarea::make('exoneration_reason')
                            ->label('Motivo de la Beca / Exoneración')
                            ->rows(2)
                            ->visible(fn (Get $get): bool => (bool) $get('exonerated')),

                        Toggle::make('allow_overcapacity')
                            ->label('Permitir sobre-cupo (excepción administrativa)')
                            ->default(false)
                            ->visible(fn (): bool => (bool) auth()->user()?->isAdminOrRoot()),
                    ])
                    ->action(function (CourseClassStudent $record, array $data): void {
                        $targetClass = CourseClass::find($data['target_class_id']);

                        if (! $targetClass) {
                            Notification::make()->danger()->title('Clase destino no encontrada')->send();

                            return;
                        }

                        try {
                            StudentEnrollmentService::transfer(
                                origin: $record,
                                targetClass: $targetClass,
                                attrs: [
                                    'transfer_date' => $data['transfer_date'] ?? now()->toDateString(),
                                    'academic_level' => $data['academic_level'] ?? null,
                                    'exonerated' => (bool) ($data['exonerated'] ?? false),
                                    'exoneration_reason' => $data['exoneration_reason'] ?? null,
                                ],
                                allowOvercapacity: (bool) ($data['allow_overcapacity'] ?? false),
                            );

                            Notification::make()
                                ->success()
                                ->title('Cambio de clase realizado')
                                ->body("Se transfirió de {$record->courseClass?->name} a {$targetClass->name} preservando el historial.")
                                ->send();
                        } catch (DomainException $e) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo realizar el cambio')
                                ->body($e->getMessage())
                                ->send();
                        }
                    }),

                Action::make('finishEnrollment')
                    ->label('Finalizar')
                    ->icon('heroicon-o-check-badge')
                    ->color('info')
                    ->visible(fn (CourseClassStudent $record): bool => (bool) $record->is_active)
                    ->requiresConfirmation()
                    ->modalHeading('Finalizar inscripción en esta clase')
                    ->modalDescription('El registro se conserva en el historial con estatus "Finalizado" y fecha de salida.')
                    ->form([
                        DatePicker::make('finished_at')
                            ->label('Fecha de Finalización')
                            ->default(now())
                            ->required(),
                    ])
                    ->action(function (CourseClassStudent $record, array $data): void {
                        StudentEnrollmentService::close(
                            enrollment: $record,
                            status: EnrollmentStatus::Finished,
                            finishedAt: $data['finished_at'] ?? now()->toDateString(),
                        );

                        Notification::make()
                            ->success()
                            ->title('Clase finalizada')
                            ->body('El registro quedó guardado en el historial académico.')
                            ->send();
                    }),

                Action::make('dropEnrollment')
                    ->label('Retirar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (CourseClassStudent $record): bool => (bool) $record->is_active)
                    ->requiresConfirmation()
                    ->modalHeading('Retirar estudiante de esta clase')
                    ->modalDescription('El registro se conserva en el historial con estatus "Retirado" y fecha de salida (no se borra).')
                    ->form([
                        DatePicker::make('finished_at')
                            ->label('Fecha de Retiro')
                            ->default(now())
                            ->required(),
                    ])
                    ->action(function (CourseClassStudent $record, array $data): void {
                        StudentEnrollmentService::close(
                            enrollment: $record,
                            status: EnrollmentStatus::Dropped,
                            finishedAt: $data['finished_at'] ?? now()->toDateString(),
                        );

                        Notification::make()
                            ->warning()
                            ->title('Estudiante retirado de la clase')
                            ->body('Se conservó la trazabilidad en el historial.')
                            ->send();
                    }),

                Action::make('editEnrollment')
                    ->label('Editar')
                    ->icon('heroicon-o-pencil-square')
                    ->fillForm(fn (CourseClassStudent $record): array => [
                        'academic_level' => $record->academic_level,
                        'status' => $record->status,
                        'enrolled_at' => $record->enrolled_at?->toDateString(),
                        'finished_at' => $record->finished_at?->toDateString(),
                        'exonerated' => (bool) $record->exonerated,
                        'exoneration_reason' => $record->exoneration_reason,
                        'allow_overcapacity' => false,
                    ])
                    ->form([
                        Select::make('academic_level')
                            ->label('Nivel Académico')
                            ->options($levelsMap)
                            ->searchable()
                            ->nullable(),

                        Select::make('status')
                            ->label('Estatus')
                            ->options(EnrollmentStatus::class)
                            ->required(),

                        DatePicker::make('enrolled_at')
                            ->label('Fecha de Ingreso')
                            ->required(),

                        DatePicker::make('finished_at')
                            ->label('Fecha de Salida')
                            ->nullable(),

                        Toggle::make('exonerated')
                            ->label('Beca / Exoneración de mensualidades')
                            ->live(),

                        Textarea::make('exoneration_reason')
                            ->label('Motivo de la Beca / Exoneración')
                            ->rows(2)
                            ->visible(fn (Get $get): bool => (bool) $get('exonerated')),

                        Toggle::make('allow_overcapacity')
                            ->label('Permitir sobre-cupo (si reactiva en clase llena)')
                            ->default(false)
                            ->visible(fn (): bool => (bool) auth()->user()?->isAdminOrRoot()),
                    ])
                    ->action(function (CourseClassStudent $record, array $data): void {
                        try {
                            StudentEnrollmentService::update(
                                enrollment: $record,
                                attrs: $data,
                                allowOvercapacity: (bool) ($data['allow_overcapacity'] ?? false),
                            );

                            Notification::make()->success()->title('Inscripción actualizada')->send();
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title('Error al actualizar')->body($e->getMessage())->send();
                        }
                    }),

                Action::make('forceDeleteEnrollment')
                    ->label('Eliminar (error de carga)')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => (bool) auth()->user()?->isRoot())
                    ->requiresConfirmation()
                    ->modalHeading('Eliminar registro histórico permanentemente')
                    ->modalDescription('Solo para corregir errores de carga (rol root). Esta acción elimina físicamente la fila del historial.')
                    ->action(function (CourseClassStudent $record): void {
                        $student = $this->getOwnerRecord();
                        CourseClassPaymentService::cancelPendingForEnrollment((int) $record->id);
                        $record->delete();
                        StudentFeesService::syncExoneration($student);

                        Notification::make()->success()->title('Registro eliminado por root')->send();
                    }),
            ]);
    }
}
